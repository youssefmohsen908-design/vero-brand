<?php

namespace App\Http\Controllers\Admin;

use App\Support\Db;
use App\Support\Receipts;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateOrderStatusRequest;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AdminOrderController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:' . implode(',', array_keys(config('vero.order_transitions')))],
            'payment_status' => ['nullable', 'in:awaiting_review,pending_payment,paid,failed,refunded,partially_refunded,payment_review,rejected'],
            'q' => ['nullable', 'string', 'max:100'],
            'needs_review' => ['nullable', 'boolean'],
        ]);
        $q = trim((string) ($filters['q'] ?? ''));
        $like = '%' . addcslashes($q, '%_\\') . '%';

        $orders = Order::query()
            ->when($filters['status'] ?? null, fn ($w, $v) => $w->where('status', $v))
            ->when($filters['payment_status'] ?? null, fn ($w, $v) => $w->where('payment_status', $v))
            ->when($filters['needs_review'] ?? false, fn ($w) => $w->where('payment_needs_review', true))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('order_number', Db::like(), $like)
                ->orWhere('customer_name', Db::like(), $like)
                ->orWhere('phone', Db::like(), $like)))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.orders.index', [
            'orders' => $orders,
            'statusCounts' => Order::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function show(Order $order): View
    {
        $order->load('items', 'histories.user', 'user');

        return view('admin.orders.show', compact('order'));
    }

    public function update(UpdateOrderStatusRequest $request, Order $order, OrderService $orders): RedirectResponse
    {
        $orders->transition(
            $order,
            $request->validated('status'),
            $request->validated('payment_status'),
            $request->user(),
            $request->validated('note'),
        );

        return back()->with('success', __('admin.msg_order_updated'));
    }

    public function receipt(Order $order): Response
    {
        abort_unless(Receipts::exists($order->receipt_path), 404);
        ActivityLog::record('order.receipt_viewed', $order);

        return Receipts::response($order->receipt_path);
    }
}

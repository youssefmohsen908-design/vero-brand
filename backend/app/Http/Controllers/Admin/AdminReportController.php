<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminReportController extends Controller
{
    public function index(Request $request): View
    {
        [$from, $to] = $this->range($request);
        $placed = fn () => Order::query()->whereBetween('created_at', [$from, $to]);
        $collected = fn () => Order::query()->whereBetween('paid_at', [$from, $to]);
        $refunds = fn () => DB::table('stripe_refund_entries')->whereBetween('created_at', [$from, $to]);
        $summary = [
            'orders' => $placed()->count(),
            'revenue' => (float) $collected()->sum('total'),
            'refunded' => ((int) $refunds()->sum('delta_cents')) / 100,
            'cancelled' => $placed()->whereIn('status', ['cancelled', 'rejected'])->count(),
        ];

        $daily = [];
        foreach ($placed()->selectRaw('DATE(created_at) as day, COUNT(*) as orders')->groupBy('day')->get() as $row) {
            $daily[$row->day]['orders'] = $row->orders;
        }
        foreach ($collected()->selectRaw('DATE(paid_at) as day, SUM(total) as revenue')->groupBy('day')->get() as $row) {
            $daily[$row->day]['revenue'] = $row->revenue;
        }
        foreach ($refunds()->selectRaw('DATE(created_at) as day, SUM(delta_cents) as cents')->groupBy('day')->get() as $row) {
            $daily[$row->day]['refunded'] = $row->cents / 100;
        }
        ksort($daily);

        $byMethod = $collected()->selectRaw('payment_method, COUNT(*) as cnt, SUM(total) as revenue')
            ->groupBy('payment_method')->get();

        // Units on currently paid/partially refunded orders only; money is not allocated across products.
        $topProducts = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereBetween('orders.paid_at', [$from, $to])
            ->whereNotIn('orders.status', ['cancelled', 'rejected'])
            ->whereIn('orders.payment_status', ['paid', 'partially_refunded'])
            ->selectRaw('order_items.product_name, SUM(order_items.quantity) as qty')
            ->groupBy('order_items.product_name')->orderByDesc('qty')->limit(10)->get();

        // Stock: current levels of every product that tracks stock (lowest first).
        $stock = Product::whereNotNull('stock_quantity')
            ->orderBy('stock_quantity')
            ->limit(100)
            ->get(['id', 'name', 'stock_quantity', 'is_available']);

        return view('admin.reports', compact('from', 'to', 'summary', 'daily', 'byMethod', 'topProducts', 'stock'));
    }

    /** CSV of the orders in the period. Opens in Excel with Arabic text intact (UTF-8 with BOM). */
    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        ActivityLog::record('reports.exported', null, ['from' => $from->toDateString(), 'to' => $to->toDateString()]);

        $filename = 'vero-orders-' . $from->format('Ymd') . '-' . $to->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($from, $to) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['order_number', 'created_at', 'paid_at', 'last_stripe_refund_at', 'status', 'payment_method', 'payment_status', 'needs_reconciliation', 'currency', 'subtotal', 'discount_amount', 'delivery_fee', 'total', 'stripe_refunded_amount']);

            Order::query()
                ->where(fn ($query) => $query->whereBetween('created_at', [$from, $to])->orWhereBetween('paid_at', [$from, $to])
                    ->orWhereIn('id', DB::table('stripe_refund_entries')->select('order_id')->whereBetween('created_at', [$from, $to])))
                ->chunkById(500, function ($orders) use ($out) {
                    foreach ($orders as $order) {
                        fputcsv($out, array_map([self::class, 'safeCell'], [
                            $order->order_number, $order->created_at->toIso8601String(), $order->paid_at?->toIso8601String(),
                            $order->refunded_at?->toIso8601String(), $order->status, $order->payment_method, $order->payment_status, $order->payment_needs_review ? 'yes' : 'no',
                            config('vero.currency'), $order->subtotal, $order->discount_amount, $order->delivery_fee, $order->total,
                            number_format($order->refunded_cents / 100, 2, '.', ''),
                        ]));
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Spreadsheet formula-injection guard: a cell starting with = + - @ is written as text. */
    public static function safeCell(mixed $value): string
    {
        $text = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'" . $text : $text;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        $to = Carbon::parse($data['to'] ?? now())->endOfDay();
        $from = Carbon::parse($data['from'] ?? now()->subDays(29))->startOfDay();

        if ($from->gt($to) || $from->diffInDays($to) > 366) {
            throw ValidationException::withMessages(['from' => __('admin.reports_bad_range')]);
        }

        return [$from, $to];
    }
}

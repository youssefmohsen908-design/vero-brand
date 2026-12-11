<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\EmailLog;
use App\Models\Complaint;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function index(): View
    {
        $tz = config('app.timezone');
        $days = collect(range(6, 0))->map(fn ($i) => now($tz)->subDays($i)->startOfDay());

        $byPlaced = Order::where('created_at', '>=', $days->first())
            ->selectRaw('DATE(created_at) as day, COUNT(*) as cnt')->groupBy('day')->get()->keyBy('day');
        $byCollected = Order::where('paid_at', '>=', $days->first())
            ->selectRaw('DATE(paid_at) as day, SUM(total) as revenue')->groupBy('day')->get()->keyBy('day');

        $chart = $days->map(function ($day) use ($byPlaced, $byCollected) {
            $key = $day->format('Y-m-d');

            return [
                'label' => $day->locale(app()->getLocale())->translatedFormat('D'),
                'date' => $day->format('d/m'),
                'orders' => (int) ($byPlaced[$key]->cnt ?? 0),
                'revenue' => (float) ($byCollected[$key]->revenue ?? 0),
            ];
        });

        $statusCounts = Order::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $since = now()->subDay();
        $alerts = [
            'failed_payments' => Order::where('payment_status', 'failed')->where('created_at', '>=', $since)->count(),
            'stale_card' => Order::whereIn('payment_method', ['card', 'stripe'])->where('status', 'pending')->whereIn('payment_status', ['pending_payment', 'failed'])->where('created_at', '<', now()->subHour())->count(),
            'payment_problems' => ActivityLog::whereIn('action', ['payment.webhook_invalid', 'payment.amount_mismatch', 'payment.reconciliation_required'])->where('created_at', '>=', $since)->count(),
            'mail_failed' => EmailLog::where('status', 'failed')->where('created_at', '>=', $since)->count(),
        ];

        return view('admin.dashboard', [
            'alerts' => $alerts,
            'ordersCount' => (int) $statusCounts->sum(),
            'todayOrders' => Order::where('created_at', '>=', now($tz)->startOfDay())->count(),
            'pendingOrders' => (int) ($statusCounts['pending'] ?? 0),
            'productsCount' => Product::count(),
            'customersCount' => User::where('role', 'customer')->where('is_admin', false)->count(),
            'openComplaints' => Complaint::where('status', 'open')->count(),
            'revenue' => Order::whereNotNull('paid_at')->sum('total'),
            'statusCounts' => $statusCounts,
            'chart' => $chart,
            'chartMax' => max(1, (int) $chart->max('orders')),
            'latestOrders' => Order::latest()->limit(6)->get(),
            'latestComplaints' => Complaint::with('user')->where('status', '!=', 'resolved')->latest()->limit(5)->get(),
            'lowStock' => Product::whereNotNull('stock_quantity')->where('stock_quantity', '<=', 5)->orderBy('stock_quantity')->limit(5)->get(),
        ]);
    }

    public function activity(): View
    {
        return view('admin.activity', ['logs' => ActivityLog::with('user')->latest()->paginate(50)]);
    }
}

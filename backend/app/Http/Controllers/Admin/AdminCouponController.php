<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Coupon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminCouponController extends Controller
{
    public function index(): View
    {
        return view('admin.coupons', ['coupons' => Coupon::latest('id')->paginate(30)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'type' => ['required', 'in:percent,fixed'],
            'value' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'min_subtotal' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'ends_at' => ['nullable', 'date', 'after:now'],
        ]);

        $code = Coupon::normalize($data['code']);
        if (Coupon::where('code', $code)->exists()) {
            throw ValidationException::withMessages(['code' => __('admin.coupon_exists')]);
        }
        if ($data['type'] === 'percent' && (float) $data['value'] > 100) {
            throw ValidationException::withMessages(['value' => __('admin.coupon_percent_max')]);
        }

        $coupon = Coupon::create([
            'code' => $code,
            'type' => $data['type'],
            'value' => $data['value'],
            'min_subtotal' => $data['min_subtotal'] ?? null,
            'max_uses' => $data['max_uses'] ?? null,
            'used_count' => 0,
            'ends_at' => $data['ends_at'] ?? null,
            'is_active' => true,
        ]);

        ActivityLog::record('coupon.created', $coupon, ['code' => $coupon->code, 'type' => $coupon->type, 'value' => $coupon->value]);

        return back()->with('success', __('admin.coupon_created'));
    }

    public function toggle(Coupon $coupon): RedirectResponse
    {
        $coupon->update(['is_active' => ! $coupon->is_active]);
        ActivityLog::record('coupon.toggled', $coupon, ['code' => $coupon->code, 'active' => $coupon->is_active]);

        return back()->with('success', __('admin.coupon_saved'));
    }
}

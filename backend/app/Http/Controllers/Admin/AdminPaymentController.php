<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminPaymentController extends Controller
{
    public function edit(): View
    {
        return view('admin.payments', ['methods' => PaymentMethod::orderBy('sort_order')->orderBy('id')->get()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'methods' => ['required', 'array'],
            'methods.*.account_name' => ['nullable', 'string', 'max:150'],
            'methods.*.account_number' => ['nullable', 'string', 'max:255'],
            'methods.*.instructions' => ['nullable', 'string', 'max:1000'],
        ]);

        $input = $request->input('methods', []);
        $methods = PaymentMethod::all();

        $blocked = PaymentMethod::blockedCodes();
        $enabled = $methods->filter(fn ($m) => ! in_array($m->code, $blocked, true) && ! empty($input[$m->code]['is_enabled']));
        if ($enabled->isEmpty()) {
            return back()->withInput()->withErrors(['methods' => __('admin.msg_need_one_method')]);
        }

        $changed = [];
        foreach ($methods as $method) {
            $row = $input[$method->code] ?? [];
            $method->fill([
                'is_enabled' => ! in_array($method->code, $blocked, true) && ! empty($row['is_enabled']),
                'account_name' => $this->clean($row['account_name'] ?? null),
                'account_number' => $this->clean($row['account_number'] ?? null),
                'instructions' => $this->clean($row['instructions'] ?? null),
            ]);
            if ($method->isDirty()) {
                // Account numbers are deliberately not written to the activity log.
                $changed[] = $method->code;
                $method->save();
            }
        }

        if ($changed) {
            ActivityLog::record('payments.updated', null, ['methods' => $changed]);
        }

        return back()->with('success', __('admin.msg_payments_saved'));
    }

    private function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}

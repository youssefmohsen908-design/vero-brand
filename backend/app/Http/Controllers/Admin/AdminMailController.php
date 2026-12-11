<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\NoticeMail;
use App\Models\ActivityLog;
use App\Models\AppSetting;
use App\Models\EmailLog;
use App\Support\MailDelivery;
use App\Support\MailSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminMailController extends Controller
{
    public function edit(): View
    {
        return view('admin.mail', [
            'fromAddress' => MailSettings::fromAddress(),
            'fromName' => MailSettings::fromName(),
            'logs' => EmailLog::latest('id')->limit(30)->get(),
            'failedToday' => EmailLog::where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(),
        ]);
    }

    /** Saves the verification sender: the address and name that every email shows. */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'from_address' => ['required', 'string', 'email:rfc', 'max:190'],
            'from_name' => ['required', 'string', 'max:100'],
        ]);

        $address = Str::lower(trim($data['from_address']));
        AppSetting::put('mail_from_address', $address);
        AppSetting::put('mail_from_name', trim($data['from_name']));

        ActivityLog::record('mail.sender_updated', null, ['address' => $address]);

        return back()->with('success', __('admin.mail_saved'));
    }

    /** Sends a test message to the signed-in admin's own email, so the sender can be checked. */
    public function test(Request $request): RedirectResponse
    {
        $to = $request->user()->email;
        if (! $to) {
            return back()->withErrors(['test' => __('admin.mail_no_email')]);
        }

        $sent = MailDelivery::send('resend', $to, new NoticeMail(__('mail.test_subject'), [__('mail.test_body')]));

        return $sent
            ? back()->with('success', __('admin.mail_test_sent', ['email' => $to]))
            : back()->withErrors(['test' => __('admin.mail_test_failed')]);
    }
}

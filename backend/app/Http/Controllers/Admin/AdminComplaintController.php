<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Complaint;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminComplaintController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');

        return view('admin.complaints.index', [
            'complaints' => Complaint::with('user')
                ->when(in_array($status, Complaint::STATUSES, true), fn ($w) => $w->where('status', $status))
                ->latest()->paginate(20)->withQueryString(),
            'counts' => Complaint::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function show(Complaint $complaint): View
    {
        $complaint->load('user', 'repliedBy');

        return view('admin.complaints.show', compact('complaint'));
    }

    public function update(Request $request, Complaint $complaint): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Complaint::STATUSES)],
            'admin_reply' => ['nullable', 'string', 'max:3000'],
        ]);

        $reply = trim((string) ($data['admin_reply'] ?? ''));
        $replyChanged = $reply !== '' && $reply !== (string) $complaint->admin_reply;

        $complaint->status = $data['status'];
        if ($replyChanged) {
            $complaint->admin_reply = $reply;
            $complaint->replied_at = now();
            $complaint->replied_by = $request->user()->id;
        }
        $complaint->save();

        ActivityLog::record('complaint.updated', $complaint, ['status' => $complaint->status, 'replied' => $replyChanged]);

        return back()->with('success', __('admin.msg_complaint_saved'));
    }
}

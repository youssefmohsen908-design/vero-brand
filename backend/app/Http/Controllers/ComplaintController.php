<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreComplaintRequest;
use App\Models\Complaint;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ComplaintController extends Controller
{
    public function index(): View
    {
        return view('complaints.index', ['complaints' => Complaint::where('user_id', auth()->id())->latest()->get()]);
    }

    public function store(StoreComplaintRequest $r): RedirectResponse
    {
        Complaint::create(['user_id' => auth()->id(), ...$r->validated(), 'status' => 'open']);

        return back()->with('success', __('messages.complaint_sent'));
    }
}

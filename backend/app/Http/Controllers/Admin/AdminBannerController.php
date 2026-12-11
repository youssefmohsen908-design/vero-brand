<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Banner;
use App\Support\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminBannerController extends Controller
{
    public function index(): View
    {
        return view('admin.banners.index', ['banners' => Banner::orderBy('sort_order')->orderByDesc('id')->get()]);
    }

    public function create(): View
    {
        return view('admin.banners.form', ['banner' => new Banner(['is_active' => true, 'sort_order' => 0])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);
        $data['image_path'] = Media::resolve($request, null, 'banners');
        $banner = Banner::create($data);
        ActivityLog::record('banner.created', $banner, ['title' => $banner->title]);

        return redirect()->route('admin.banners.index')->with('success', __('admin.msg_banner_added'));
    }

    public function edit(Banner $banner): View
    {
        return view('admin.banners.form', compact('banner'));
    }

    public function update(Request $request, Banner $banner): RedirectResponse
    {
        $data = $this->validated($request, false);
        // A banner always needs a picture: "remove" is not allowed without a replacement.
        $request->merge(['remove_image' => false]);
        $data['image_path'] = Media::resolve($request, $banner->image_path, 'banners') ?? $banner->image_path;
        $banner->update($data);
        ActivityLog::record('banner.updated', $banner, ['title' => $banner->title]);

        return redirect()->route('admin.banners.index')->with('success', __('admin.msg_banner_saved'));
    }

    public function toggle(Banner $banner): RedirectResponse
    {
        $banner->update(['is_active' => ! $banner->is_active]);
        ActivityLog::record('banner.toggled', $banner, ['is_active' => $banner->is_active]);

        return back()->with('success', $banner->is_active ? __('admin.msg_banner_on') : __('admin.msg_banner_off'));
    }

    public function destroy(Banner $banner): RedirectResponse
    {
        ActivityLog::record('banner.deleted', $banner, ['title' => $banner->title]);
        Media::delete($banner->image_path);
        $banner->delete();

        return redirect()->route('admin.banners.index')->with('success', __('admin.msg_banner_deleted'));
    }

    private function validated(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'link_url' => ['nullable', 'string', 'max:500', function ($attr, $value, $fail) {
                $ok = ($value === null || $value === '')
                    || (str_starts_with($value, '/') && ! str_starts_with($value, '//'))
                    || (str_starts_with($value, 'https://') && filter_var($value, FILTER_VALIDATE_URL));
                if (! $ok) {
                    $fail(__('admin.msg_banner_link'));
                }
            }],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'image' => array_merge(Media::RULES_FILE, $creating ? ['required_without:image_url'] : []),
            'image_url' => array_merge(Media::RULES_URL, $creating ? ['required_without:image'] : []),
        ], [
            'image.required_without' => __('admin.msg_image_required'),
            'image_url.required_without' => __('admin.msg_image_required'),
        ]);

        unset($data['image'], $data['image_url']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}

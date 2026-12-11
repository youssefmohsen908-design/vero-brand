@if ($paginator->hasPages())
<nav class="pager" aria-label="{{ __('admin.pager_aria') }}">
  <a class="btn btn-ghost btn-sm" href="{{ $paginator->nextPageUrl() ?? '#' }}" @if(!$paginator->hasMorePages()) aria-disabled="true" @endif>{{ __('admin.next') }} <i class="fa-solid {{ app()->getLocale()==='ar'?'fa-chevron-left':'fa-chevron-right' }}"></i></a>
  <span>{{ __('admin.page_of', ['cur' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</span>
  <a class="btn btn-ghost btn-sm" href="{{ $paginator->previousPageUrl() ?? '#' }}" @if($paginator->onFirstPage()) aria-disabled="true" @endif><i class="fa-solid {{ app()->getLocale()==='ar'?'fa-chevron-right':'fa-chevron-left' }}"></i> {{ __('admin.prev') }}</a>
</nav>
@endif

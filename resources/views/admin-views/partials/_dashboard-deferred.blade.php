{{-- Drawn in place of a card whose numbers are not cached yet. After load, module-dashboard.js
     fetches each one with its own request, in parallel, and swaps the result in. --}}
<div class="d-flex justify-content-center py-5" data-mdb-deferred="{{ $section }}" data-error-text="{{ translate('messages.Could not load this data. Please try again.') }}">
    <span class="spinner-border text--primary" role="status" aria-label="{{ translate('messages.loading') }}"></span>
</div>

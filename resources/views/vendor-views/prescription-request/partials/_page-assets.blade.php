@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/prescription-request.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/prescription-request.css')) }}">
@endpush
@push('script_2')
    <script src="{{ asset('public/assets/admin/js/view-pages/prescription-request.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/prescription-request.js')) }}"></script>
@endpush

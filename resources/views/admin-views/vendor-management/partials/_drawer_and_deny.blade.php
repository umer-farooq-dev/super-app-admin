{{--
    One drawer and one deny dialog for the page, filled on demand.
    - [data-drawer-url] on any element opens the drawer with that URL's HTML.
    - [data-deny-url] opens the deny dialog posting to that URL; [data-deny-title] and
      [data-deny-text] set its wording ("Deny the store request?" vs "Deny the vendor request?").
    Handlers are delegated: the drawer body is loaded over ajax, and its own buttons use them too.
--}}
{{-- The drawers' shared look (vendor request and store request designs): header, cards, info rows, map, footer. --}}
<style>
    .vrd { color: #222324; }
    .vrd__header { height: 64px; padding: 0 30px; background: #F7F8FA; }
    .vrd__title { font-size: 18px; font-weight: 700; color: #222324; }
    .vrd__close { width: 24px; height: 24px; border-radius: 50%; background: #fff; color: #222324; font-size: 16px; line-height: 1; }
    .vrd__body { padding: 20px; }
    .vrd__badge { font-size: 12px; line-height: 16px; padding: 2px 6px; border-radius: 4px; font-weight: 400; }
    .vrd__badge--pending { background: #EFF4FF; color: #5C8FFC; }
    .vrd__badge--denied { background: #FFECEC; color: #FF4040; }
    .vrd__badge--approved { background: #E6F6EF; color: #04BB7B; }
    .vrd__card { margin-top: 20px; padding: 20px; border-radius: 10px; background: #F9FAFC; }
    .vrd__info { display: grid; grid-template-columns: var(--vrd-label, 128px) auto 1fr; gap: 8px 10px; font-size: 14px; line-height: 20px; margin: 0; }
    .vrd__info dt { font-size: 13px; font-weight: 400; color: #646566; }
    .vrd__info dd { margin: 0; color: #222324; }
    .vrd__info .vrd__colon { color: #646566; }
    .vrd__map { height: 220px; margin-top: 16px; border: 1px solid #D5DCE5; border-radius: 8px; overflow: hidden; }
    .vrd__footer { padding: 20px 30px; background: #fff; box-shadow: 0 -4px 20px rgba(0, 0, 0, 0.05); }
    .vrd__footer .btn { flex: 1 1 0; height: 45px; padding: 0 10px; white-space: nowrap; border: 0; border-radius: 5px; font-size: 14px; font-weight: 400; }
    .vrd__footer .vrd__btn--deny { background: #FFECEC; color: #FF4040 !important; }
    .vrd__footer .vrd__btn--edit { background: #E8EAED; color: #222324 !important; }
    .vrd__footer .vrd__btn--approve { background: #107980; color: #fff !important; font-weight: 600; }
</style>
<div id="vendor-drawer" class="custom-offcanvas d-flex flex-column justify-content-between" style="--offcanvas-width: 500px">
    <div id="vendor-drawer-body" class="h-100"></div>
</div>
<div id="offcanvasOverlay" class="offcanvas-overlay"></div>

<style>
    #denyModal .modal-dialog { max-width: 500px; }
    #denyModal .modal-content { border: 0; border-radius: 10px; }
    .deny-modal { position: relative; padding: 62px 30px 40px; text-align: center; }
    .deny-modal__close { position: absolute; top: 9px; right: 10px; width: 32px; height: 32px; border: 0; border-radius: 50%; background: #F0F2F7; color: #A7A7A7; padding: 0; display: flex; align-items: center; justify-content: center; }
    .deny-modal__icon { display: block; width: 60px; height: 60px; margin: 0 auto 20px; }
    .deny-modal__title { font-size: 18px; font-weight: 700; line-height: 24px; color: #222324; margin-bottom: 8px; }
    .deny-modal__text { font-size: 14px; line-height: 22px; color: #646566; max-width: 420px; margin: 0 auto 30px; }
    .deny-modal__label { display: block; font-size: 14px; line-height: 20px; color: #222324; margin-bottom: 10px; text-align: start; }
    .deny-modal__label span { color: #FF4040; margin-inline-start: 3px; }
    .deny-modal__note { display: block; width: 100%; height: 88px; padding: 12px 15px; border: 1px solid #E9E9EA; border-radius: 5px; font-size: 14px; line-height: 20px; color: #222324; resize: vertical; }
    .deny-modal__note::placeholder { color: #A7A7A7; }
    .deny-modal__note:focus { outline: 0; border-color: #FF4040; }
    .deny-modal__actions { display: flex; justify-content: center; gap: 20px; margin-top: 30px; }
    .deny-modal__actions .btn { width: 160px; height: 45px; border: 0; border-radius: 5px; font-size: 14px; }
    .deny-modal__actions .deny-modal__cancel { background: #E8EAED; color: #222324 !important; font-weight: 400; }
    .deny-modal__actions .deny-modal__submit { background: #FF4040; color: #fff !important; font-weight: 600; }
</style>
<div class="modal fade" id="denyModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="deny-modal">
                <button type="button" class="deny-modal__close" data-dismiss="modal" aria-label="{{ translate('Close') }}">
                    <svg width="10" height="10" viewBox="0 0 10 10" aria-hidden="true"><path d="M1 1l8 8M9 1l-8 8" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/></svg>
                </button>
                <img src="{{ asset('public/assets/admin/img/deny-vendor.svg') }}" alt="" class="deny-modal__icon">
                <h4 class="deny-modal__title" id="deny-title"></h4>
                <p class="deny-modal__text" id="deny-text"></p>
                <form id="deny-form" method="post">
                    @csrf
                    <label class="deny-modal__label" for="deny-note">{{ translate('Denied Note') }}<span>*</span></label>
                    <textarea name="rejection_note" id="deny-note" class="deny-modal__note" maxlength="500" required
                              placeholder="{{ translate('Type why you want to deny this request') }}"></textarea>
                    <div class="deny-modal__actions">
                        <button type="button" class="btn deny-modal__cancel" data-dismiss="modal">{{ translate('messages.Cancel') }}</button>
                        <button type="submit" class="btn deny-modal__submit">{{ translate('Yes, Deny') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

@push('script_2')
    @include('partials._google-maps')
    <script>
        "use strict";
        $(function () {
            const drawer = $('#vendor-drawer');
            const overlay = $('#offcanvasOverlay');

            function closeDrawer() {
                drawer.removeClass('open');
                overlay.removeClass('show');
            }

            $(document).on('click', '[data-drawer-url]', function (e) {
                e.preventDefault();
                $('#vendor-drawer-body').html(
                    '<div class="d-flex align-items-center justify-content-center h-100">' +
                    '<div class="spinner-border text--primary" role="status"></div></div>'
                );
                drawer.addClass('open');
                overlay.addClass('show');

                $.get($(this).data('drawer-url'), function (html) {
                    $('#vendor-drawer-body').html(html);
                    drawDrawerMap();
                }).fail(function () {
                    toastr.error(@json(translate('messages.Something went wrong')));
                    closeDrawer();
                });
            });

            // [data-drawer-map]: a pin on data-lat/lng, with the zone from data-zone-url shaded behind it.
            function drawDrawerMap() {
                const el = $('#vendor-drawer [data-drawer-map]')[0];
                if (!el) {
                    return;
                }
                GMaps.ready(function () {
                    const position = {lat: Number(el.dataset.lat), lng: Number(el.dataset.lng)};
                    const map = GMaps.createMap(el, {center: position, zoom: 13, disableDefaultUI: true, zoomControl: true});
                    const pin = document.createElement('div');
                    pin.innerHTML = '<svg width="23" height="46" viewBox="0 0 23 46"><rect x="9.5" y="18" width="4" height="28" rx="2" fill="#E54362"/><circle cx="11.5" cy="11.5" r="11.5" fill="#E54362"/></svg>';
                    GMaps.addMarker(map, {position: position, content: pin});

                    if (el.dataset.zoneUrl) {
                        $.get(el.dataset.zoneUrl, function (zone) {
                            const bounds = new google.maps.LatLngBounds(position);
                            zone.coordinates.forEach(point => bounds.extend(point));
                            map.fitBounds(bounds, 10);
                            // A country-sized zone would shrink the pin to nothing; stay on the address then.
                            google.maps.event.addListenerOnce(map, 'idle', function () {
                                if (map.getZoom() < 10) {
                                    map.setCenter(position);
                                    map.setZoom(13);
                                }
                            });
                            new google.maps.Polygon({
                                map: map, paths: zone.coordinates, clickable: false,
                                strokeColor: '#8A8A8A', strokeWeight: 1, fillColor: '#000000', fillOpacity: 0.2,
                            });
                        });
                    }
                });
            }

            $(document).on('click', '#vendor-drawer .offcanvas-close, #offcanvasOverlay', closeDrawer);

            $(document).on('click', '[data-deny-url]', function () {
                closeDrawer();
                $('#deny-form').attr('action', $(this).data('deny-url'))[0].reset();
                $('#deny-title').text($(this).data('deny-title'));
                $('#deny-text').text($(this).data('deny-text'));
                $('#denyModal').modal('show');
            });
        });
    </script>
@endpush

{{-- The warning every admin-side store delete shows, in one place because the same delete is
     offered from five screens -- the vendor page's stores and requests tabs, Store Management's
     list, the store view header, and the Rental and Service provider lists -- and the copy has to
     say the same thing on all of them.

     Since multi-store finding F-27 the delete takes the store's whole catalogue and content with
     it; none of those five confirms said so, and two of them said only that unused plan time is
     refunded. "What it offers" is deliberately neutral, so one string reads correctly for a store,
     a Rental provider and a Service provider alike and nothing has to branch in a view.

     $formId is the hidden delete form the including screen submits -- it differs per screen, which
     is why it is a parameter. Goes inside the <a> tag's attribute list. --}}
data-id="{{ $formId }}"
data-title="{{ translate('This deletes everything in it') }}"
data-message="{{ translate('Everything it holds goes with it: what it offers, plus its coupons, ads, categories, reviews and wishlist entries. Past orders and payment records are kept, and unused plan time goes back to the vendor\'s wallet. This cannot be undone.') }}"
data-confirm-btn="{{ translate('Continue anyway') }}"
data-cancel-btn="{{ translate('Cancel') }}"

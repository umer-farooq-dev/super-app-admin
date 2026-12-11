{{-- data-confirm-* attributes for _vehicle-confirm-modal. @param string $kind  'status' | 'delete'  @param \Modules\Rental\Entities\Vehicle $vehicle --}}
@if ($kind === 'delete')
    data-confirm-title="{{ translate('Delete this vehicle?') }}"
    data-confirm-text="{{ translate('This cannot be undone.') }}"
    data-confirm-notes="{{ json_encode([
        translate('The vehicle is removed for good and cannot be restored.'),
        translate('Customers can no longer see or book it.'),
        translate('Its identity units (VIN and license plate), rates and translations are deleted.'),
        translate('Its photos and documents are deleted, except photos that past trips still show.'),
        translate('Past trips keep the vehicle name, photo and fare as booked.'),
        translate('It cannot be deleted while it has a pending, confirmed or running trip.'),
    ]) }}"
    data-confirm-form="vehicle-{{ $vehicle->id }}"
@elseif ($vehicle->status)
    data-confirm-title="{{ translate('Turn off this vehicle?') }}"
    data-confirm-text="{{ translate('Customers will not be able to book it while it is off.') }}"
    data-confirm-notes="{{ json_encode([
        translate('New bookings are stopped.'),
        translate('Trips that are already booked continue as normal.'),
        translate('Only an admin can turn it back on; the vendor cannot.'),
    ]) }}"
    data-confirm-url="{{ route('admin.rental.provider.vehicle.status', [$vehicle->id, 0]) }}"
@else
    data-confirm-title="{{ translate('Turn on this vehicle?') }}"
    data-confirm-text="{{ translate('It becomes bookable again.') }}"
    data-confirm-notes="[]"
    data-confirm-url="{{ route('admin.rental.provider.vehicle.status', [$vehicle->id, 1]) }}"
@endif

@php($medicine_count = $usageStats[$medicineForm->id]['medicines'] ?? 0)
@php($store_count = $usageStats[$medicineForm->id]['stores'] ?? 0)
@php($locales = $translatedLocales[$medicineForm->id] ?? [])
<tr>
    <td>
        <div class="media align-items-center max-w-250">
            <div class="avatar avatar-sm avatar-circle avatar-soft-primary mr-2">
                <span class="avatar-initials">{{ strtoupper(mb_substr($medicineForm->getRawOriginal('name') ?? '-', 0, 1)) }}</span>
            </div>
            <div class="media-body cell--truncate">
                <span class="font-weight-medium d-block text-title" title="{{ $medicineForm->name }}">{{ $medicineForm->name }}</span>
                <small class="d-block">#{{ $medicineForm->id }}</small>
            </div>
        </div>
    </td>
    <td>
        @if(count($locales))
            <span class="cell-chips">
                @foreach($locales as $locale)
                    <span class="cell-chip" title="{{ \App\CentralLogics\Helpers::get_language_name($locale) }}">{{ strtoupper($locale) }}</span>
                @endforeach
            </span>
        @else
            <span class="text-muted font-size-sm">{{ translate('messages.Default only') }}</span>
        @endif
    </td>
    <td class="col--numeric" data-order="{{ $medicine_count }}">
        <span class="badge badge-soft-{{ $medicine_count ? 'success' : 'secondary' }}"
              title="{{ $medicine_count ? translate('Medicines') . ': ' . $medicine_count : translate('messages.Not used by any medicine yet') }}">
            {{ $medicine_count }}
        </span>
    </td>
    <td class="col--numeric" data-order="{{ $store_count }}">
        <span class="badge badge-soft-{{ $store_count ? 'info' : 'secondary' }}"
              title="{{ $store_count ? translate('messages.Stores') . ': ' . $store_count : translate('messages.No store sells medicines in this form yet') }}">
            {{ $store_count }}
        </span>
    </td>
    <td data-order="{{ $medicineForm->created_at }}">
        <span title="{{ \App\CentralLogics\Helpers::time_date_format($medicineForm->created_at) }}">
            {{ \App\CentralLogics\Helpers::date_format($medicineForm->created_at) }}
        </span>
    </td>
    <td data-order="{{ $medicineForm->updated_at }}">
        <span title="{{ \App\CentralLogics\Helpers::time_date_format($medicineForm->updated_at) }}">
            {{ \App\CentralLogics\Helpers::date_format($medicineForm->updated_at) }}
        </span>
    </td>
    <td>
        <label class="toggle-switch toggle-switch-sm" for="medicine-form-status-{{ $medicineForm->id }}">
            <input type="checkbox" class="toggle-switch-input redirect-url"
                id="medicine-form-status-{{ $medicineForm->id }}"
                data-url="{{ route('admin.medicine-form.status', [$medicineForm->id, $medicineForm->status ? 0 : 1]) }}"
                {{ $medicineForm->status ? 'checked' : '' }}>
            <span class="toggle-switch-label">
                <span class="toggle-switch-indicator"></span>
            </span>
        </label>
    </td>
    <td>
        <div class="btn--container justify-content-center">
            <a class="btn action-btn action-btn--edit medicine-form-edit-btn" href="javascript:"
                data-url="{{ route('admin.medicine-form.edit', [$medicineForm->id]) }}"
                title="{{ translate('messages.Edit Medicine Form') }}">
                <i class="tio-edit"></i>
            </a>
            <a class="btn action-btn action-btn--delete medicine-form-delete-btn" href="javascript:"
                data-id="medicine-form-delete-{{ $medicineForm->id }}"
                title="{{ translate('messages.Delete Medicine Form') }}">
                <i class="tio-delete-outlined"></i>
            </a>
            <form action="{{ route('admin.medicine-form.delete', [$medicineForm->id]) }}" method="post"
                id="medicine-form-delete-{{ $medicineForm->id }}">
                @csrf @method('delete')
            </form>
        </div>
    </td>
</tr>

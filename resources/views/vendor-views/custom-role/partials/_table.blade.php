@foreach($rl as $role)
    @php($row = $display[$role['id']])
    <tr>
        <td>
            <a class="role-name d-block" href="{{route('vendor.custom-role.edit',[$role['id']])}}" title="{{ $role['name'] }}">{{ $row['name_short'] }}</a>
            <span class="d-block fs-12 text-muted">ID:{{ $role['id'] }}</span>
        </td>
        <td>
            <div class="role-perms">
                <span class="role-perms__count">{{ $row['permission_count'] }}<span class="role-perms__total">/{{ $permissionTotal }}</span></span>
                <span class="role-perms__chips">
                    @forelse (array_slice($row['permissions'], 0, 3) as $key)
                        <span class="role-chip">{{ $permissionLabels[$key] }}</span>
                    @empty
                        <span class="role-perms__none">{{ translate('No permission') }}</span>
                    @endforelse
                    @if ($row['permission_count'] > 3)
                        <span class="role-chip role-chip--more">+{{ $row['permission_count'] - 3 }}</span>
                    @endif
                </span>
            </div>
        </td>
        <td class="col--numeric">
            @if ($row['employees'])
                <span class="text--title font-weight-bold">{{ $row['employees'] }}</span>
            @else
                <span class="fs-12 text-muted">{{ translate('messages.No one yet') }}</span>
            @endif
        </td>
        <td>
            @if ($row['created_label'])
                <span class="table-when">
                    <span class="table-when__day">{{ $row['created_label'] }}</span>
                    <span class="table-when__ago" title="{{ $row['created_title'] }}">{{ $row['created_human'] }}</span>
                </span>
            @else
                <span class="text-muted">&mdash;</span>
            @endif
        </td>
        <td>
            <div class="btn--container justify-content-center">
                <a class="btn action-btn action-btn--view offcanvas-trigger data-info-show"
                    data-id="{{$role['id']}}" data-url="{{route('vendor.custom-role.view',[$role['id']])}}"
                    href="#0" data-target="#offcanvas__role_table" title="{{translate('messages.View')}}">
                    <i class="tio-visible-outlined"></i>
                </a>
                <a class="btn action-btn action-btn--edit"
                    href="{{route('vendor.custom-role.edit',[$role['id']])}}" title="{{translate('Edit role')}}">
                    <i class="tio-edit"></i>
                </a>
                @if ($row['employees'])
                    <span class="btn action-btn action-btn--delete disabled" aria-disabled="true"
                        title="{{translate('Move its employees to another role before deleting this one.')}}">
                        <i class="tio-delete-outlined"></i>
                    </span>
                @else
                    <a class="btn action-btn action-btn--delete form-alert" href="javascript:"
                        data-id="role-{{$role['id']}}" data-message="{{translate('messages.This role will be removed for good. No employee holds it, so nobody loses access.')}}"
                        title="{{translate('messages.Delete role')}}">
                        <i class="tio-delete-outlined"></i>
                    </a>
                @endif
            </div>
            <form action="{{route('vendor.custom-role.delete',[$role['id']])}}" method="post" id="role-{{$role['id']}}">
                @csrf @method('delete')
            </form>
        </td>
    </tr>
@endforeach

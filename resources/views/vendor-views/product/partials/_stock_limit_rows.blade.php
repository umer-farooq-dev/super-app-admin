{{--
    The rows of the stock-limit list. Shared by the page and by the search endpoint, which answers
    `{view: ...}` for the ajax form -- so the two can never drift apart.

    `priceLabels` is keyed by item id and arrives finished from the controller (D11: no class calls
    in a view).
--}}
@foreach($items as $key=>$item)
    <tr>
        <td>{{$key+$items->firstItem()}}</td>
        <td>
            <a class="media align-items-center" href="{{route('vendor.item.view',[$item['id']])}}">
                <img class="avatar avatar-lg mr-3 onerror-image" src="{{ $item['image_full_url'] }}"
                     data-onerror-image="{{asset('public/assets/admin/img/160x160/img2.jpg')}}" alt="{{$item->name}} image">
                <div class="media-body">
                    <h5 class="text-hover-primary mb-0">{{Str::limit($item['name'],20,'...')}}</h5>
                </div>
            </a>
        </td>
        <td>
        {{Str::limit($item->category?$item->category->name:translate('messages.Category deleted'),20,'...')}}
        </td>
        <td>
            {{ $priceLabels[$item['id']] ?? '' }}
        </td>
        <td>
            <div class="text-center">
                {{($item['stock'])}}
            </div>
        </td>
        <td>
            <div class="btn--container justify-content-center">
                <a class="btn btn-sm action-btn action-btn--edit update_quantity"
                    href="javascript:" title="{{translate('messages.Edit quantity')}}" data-id="{{ $item->id }}" data-toggle="modal" data-target="#update-quantity"><i class="tio-edit"></i>
                </a>
            </div>
        </td>
    </tr>
@endforeach

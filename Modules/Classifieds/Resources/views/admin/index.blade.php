@extends('layouts.admin.app')

@section('title', translate('C2C Classifieds, Cars & Housing'))

@section('content')
    <div class="content container-fluid">
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/business.svg') }}" alt="">
                </span>
                <span>{{ translate('SuperApp C2C Classifieds, Cars & Housing') }}</span>
            </h1>
            <form action="{{ route('admin.classifieds.toggle-auto-approve') }}" method="post" class="d-flex align-items-center gap-2">
                @csrf
                <label class="toggle-switch toggle-switch-sm d-flex align-items-center border rounded px-3 py-2 mb-0" for="superapp_c2c_auto_approve">
                    <span class="pr-2">{{ translate('Auto-Approve User Listings') }}</span>
                    <input type="checkbox" class="toggle-switch-input" id="superapp_c2c_auto_approve" name="superapp_c2c_auto_approve" value="1" {{ $autoApprove ? 'checked' : '' }} onchange="this.form.submit()">
                    <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                </label>
            </form>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header"><h5 class="card-title mb-0">{{ translate('Create Classified Category') }}</h5></div>
                    <div class="card-body">
                        <form action="{{ route('admin.classifieds.category.store') }}" method="post" enctype="multipart/form-data">
                            @csrf
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="input-label">{{ translate('Category Name') }}</label>
                                    <input type="text" name="name" class="form-control" placeholder="e.g. Used Cars" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="input-label">{{ translate('Vertical') }}</label>
                                    <select name="vertical_type" class="form-control" required>
                                        <option value="classifieds">Classifieds (OLX)</option>
                                        <option value="cars">Cars &amp; Motors</option>
                                        <option value="housing">Housing &amp; Rentals</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="input-label">{{ translate('Voice Prompt Key') }}</label>
                                    <input type="text" name="voice_prompt_key" class="form-control" placeholder="e.g. category.cars">
                                </div>
                                <div class="col-md-6">
                                    <label class="input-label">{{ translate('Icon') }}</label>
                                    <input type="file" name="icon" class="form-control" accept="image/*">
                                </div>
                                <div class="col-12 text-right mt-2">
                                    <button type="submit" class="btn btn--primary">{{ translate('Add Category') }}</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header"><h5 class="card-title mb-0">{{ translate('Dynamic Custom Attribute Builder') }}</h5></div>
                    <div class="card-body">
                        <form action="{{ route('admin.classifieds.attribute.store') }}" method="post">
                            @csrf
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="input-label">{{ translate('Category') }}</label>
                                    <select name="classified_category_id" class="form-control" required>
                                        @foreach($categories as $cat)
                                            <option value="{{ $cat->id }}">{{ $cat->name }} ({{ $cat->vertical_type }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="input-label">{{ translate('Field Name') }}</label>
                                    <input type="text" name="name" class="form-control" placeholder="e.g. Mileage or Rooms" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="input-label">{{ translate('Field Type') }}</label>
                                    <select name="field_type" class="form-control" required>
                                        <option value="text">Text</option>
                                        <option value="number">Number</option>
                                        <option value="select">Dropdown (Select)</option>
                                        <option value="boolean">Yes / No</option>
                                    </select>
                                </div>
                                <div class="col-md-8">
                                    <label class="input-label">{{ translate('Select Options (comma-separated)') }}</label>
                                    <input type="text" name="options_csv" class="form-control" placeholder="e.g. Petrol, Diesel, Hybrid">
                                </div>
                                <div class="col-md-6 d-flex align-items-center mt-2">
                                    <label class="mb-0"><input type="checkbox" name="is_required" value="1"> {{ translate('Required Field') }}</label>
                                </div>
                                <div class="col-md-6 text-right mt-2">
                                    <button type="submit" class="btn btn--primary">{{ translate('Save Attribute') }}</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h5 class="card-title mb-0">{{ translate('Categories & Custom Attributes Schema') }}</h5></div>
            <div class="table-responsive">
                <table class="table table-borderless table-thead-bordered card-table">
                    <thead class="thead-light">
                        <tr>
                            <th>{{ translate('Category') }}</th>
                            <th>{{ translate('Vertical') }}</th>
                            <th>{{ translate('Voice Key') }}</th>
                            <th>{{ translate('Dynamic Attributes') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($categories as $cat)
                            <tr>
                                <td><strong>{{ $cat->name }}</strong></td>
                                <td><span class="badge badge-soft-info">{{ $cat->vertical_type }}</span></td>
                                <td><code>{{ $cat->voice_prompt_key ?? '-' }}</code></td>
                                <td>
                                    @foreach($cat->attributes as $attr)
                                        <span class="badge badge-soft-dark mr-1">{{ $attr->name }} ({{ $attr->field_type }})</span>
                                    @endforeach
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center py-3">{{ translate('No categories yet') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">{{ translate('C2C Listings Moderation Queue') }} ({{ $listings->total() }})</h5>
                <div class="d-flex gap-2">
                    <a href="{{ route('admin.classifieds.index') }}" class="btn btn-sm btn-outline-secondary">{{ translate('All') }}</a>
                    <a href="{{ route('admin.classifieds.index', ['approval_status' => 'pending']) }}" class="btn btn-sm btn-outline-warning">{{ translate('Pending') }}</a>
                    <a href="{{ route('admin.classifieds.index', ['approval_status' => 'approved']) }}" class="btn btn-sm btn-outline-success">{{ translate('Approved') }}</a>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-borderless table-thead-bordered card-table">
                    <thead class="thead-light">
                        <tr>
                            <th>{{ translate('Title') }}</th>
                            <th>{{ translate('Category') }}</th>
                            <th>{{ translate('Price (XOF)') }}</th>
                            <th>{{ translate('Voice Note') }}</th>
                            <th>{{ translate('Approval') }}</th>
                            <th class="text-center">{{ translate('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($listings as $item)
                            <tr>
                                <td>{{ $item->title }}</td>
                                <td>{{ $item->category?->name }}</td>
                                <td>{{ number_format($item->price, 0) }} FCFA</td>
                                <td>
                                    @if($item->voice_note_full_url)
                                        <audio controls preload="none" style="height:30px;max-width:190px;"><source src="{{ $item->voice_note_full_url }}"></audio>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td><span class="badge badge-soft-info">{{ $item->approval_status }}</span></td>
                                <td class="text-center">
                                    <a href="{{ route('admin.classifieds.listing.approval', [$item->id, 'approved']) }}" class="btn btn-sm btn-outline-success">{{ translate('Approve') }}</a>
                                    <a href="{{ route('admin.classifieds.listing.approval', [$item->id, 'rejected']) }}" class="btn btn-sm btn-outline-warning">{{ translate('Reject') }}</a>
                                    <form action="{{ route('admin.classifieds.listing.destroy', $item->id) }}" method="post" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">{{ translate('Delete') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center py-4">{{ translate('No C2C listings yet') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer">{{ $listings->links() }}</div>
        </div>
    </div>
@endsection

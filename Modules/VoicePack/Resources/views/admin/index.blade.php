@extends('layouts.admin.app')

@section('title', translate('SuperApp Voice Packs'))

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/business.svg') }}" alt="">
                </span>
                <span>{{ translate('SuperApp Voice Packs (French, Mooré, Dioula)') }}</span>
            </h1>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <h5 class="card-title mb-0">{{ translate('Upload or Update Voice Prompt') }}</h5>
            </div>
            <div class="card-body">
                <form action="{{ route('admin.voice-packs.store') }}" method="post" enctype="multipart/form-data">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="input-label">{{ translate('Language') }}</label>
                            <select name="language" class="form-control" required>
                                <option value="fr">French (fr)</option>
                                <option value="moore">Mooré (moore)</option>
                                <option value="dioula">Dioula (dioula)</option>
                                <option value="en">English (en)</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="input-label">{{ translate('Scope') }}</label>
                            <select name="scope" class="form-control" required>
                                <option value="ui">UI Tooltip (ui)</option>
                                <option value="onboarding">Audio Onboarding (onboarding)</option>
                                <option value="category">Category Label (category)</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="input-label">{{ translate('Prompt Key') }}</label>
                            <input type="text" name="prompt_key" class="form-control" placeholder="e.g. onboarding.welcome" required>
                        </div>
                        <div class="col-md-3">
                            <label class="input-label">{{ translate('Display Title') }}</label>
                            <input type="text" name="title" class="form-control" placeholder="e.g. Welcome Audio" required>
                        </div>
                        <div class="col-md-4">
                            <label class="input-label">{{ translate('Audio File (MP3, OGG, WAV, M4A)') }}</label>
                            <input type="file" name="audio_file" class="form-control" accept=".mp3,.ogg,.wav,.m4a,.aac" required>
                        </div>
                        <div class="col-md-2">
                            <label class="input-label">{{ translate('Duration (sec)') }}</label>
                            <input type="number" name="duration_sec" min="1" max="300" class="form-control" placeholder="10">
                        </div>
                        <div class="col-md-6 d-flex align-items-end justify-content-end">
                            <button type="submit" class="btn btn--primary">{{ translate('Save Voice Prompt') }}</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="card-title mb-0">{{ translate('Configured Voice Prompts') }} ({{ $voicePacks->total() }})</h5>
                <form method="get" class="d-flex gap-2">
                    <select name="language" class="form-control form-control-sm">
                        <option value="">{{ translate('All Languages') }}</option>
                        <option value="fr" {{ $language === 'fr' ? 'selected' : '' }}>French (fr)</option>
                        <option value="moore" {{ $language === 'moore' ? 'selected' : '' }}>Mooré (moore)</option>
                        <option value="dioula" {{ $language === 'dioula' ? 'selected' : '' }}>Dioula (dioula)</option>
                        <option value="en" {{ $language === 'en' ? 'selected' : '' }}>English (en)</option>
                    </select>
                    <select name="scope" class="form-control form-control-sm">
                        <option value="">{{ translate('All Scopes') }}</option>
                        <option value="ui" {{ $scope === 'ui' ? 'selected' : '' }}>ui</option>
                        <option value="onboarding" {{ $scope === 'onboarding' ? 'selected' : '' }}>onboarding</option>
                        <option value="category" {{ $scope === 'category' ? 'selected' : '' }}>category</option>
                    </select>
                    <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="{{ translate('Search key or title') }}">
                    <button type="submit" class="btn btn-sm btn--primary">{{ translate('Filter') }}</button>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-borderless table-thead-bordered table-align-middle card-table">
                    <thead class="thead-light">
                        <tr>
                            <th>{{ translate('Key') }}</th>
                            <th>{{ translate('Language') }}</th>
                            <th>{{ translate('Scope') }}</th>
                            <th>{{ translate('Title') }}</th>
                            <th>{{ translate('Preview') }}</th>
                            <th>{{ translate('Version') }}</th>
                            <th>{{ translate('Status') }}</th>
                            <th class="text-center">{{ translate('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($voicePacks as $pack)
                            <tr>
                                <td><code>{{ $pack->prompt_key }}</code></td>
                                <td><span class="badge badge-soft-info">{{ $pack->language }}</span></td>
                                <td>{{ $pack->scope }}</td>
                                <td>{{ $pack->title }}</td>
                                <td>
                                    @if($pack->audio_full_url)
                                        <audio controls preload="none" style="height:32px;max-width:210px;">
                                            <source src="{{ $pack->audio_full_url }}">
                                        </audio>
                                    @endif
                                </td>
                                <td>v{{ $pack->version }}</td>
                                <td>
                                    <a href="{{ route('admin.voice-packs.status', [$pack->id, $pack->status ? 0 : 1]) }}"
                                       class="badge {{ $pack->status ? 'badge-soft-success' : 'badge-soft-danger' }}">
                                        {{ $pack->status ? translate('Active') : translate('Inactive') }}
                                    </a>
                                </td>
                                <td class="text-center">
                                    <form action="{{ route('admin.voice-packs.destroy', $pack->id) }}" method="post" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">{{ translate('Delete') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-4">{{ translate('No voice prompts uploaded yet') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer">
                {{ $voicePacks->links() }}
            </div>
        </div>
    </div>
@endsection

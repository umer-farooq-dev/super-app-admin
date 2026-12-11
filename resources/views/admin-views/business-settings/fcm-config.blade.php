@extends('layouts.admin.app')

@section('title',translate('Firebase Push Notification Setup'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{asset('public/assets/admin/img/outline/firebase.svg')}}" alt="">
                    </span>
                    <span>{{translate('messages.Firebase push notification setup')}}</span>
                </h1>
            </div>
            <div class="page-header-actions">
                <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="#firebase-modal">
                    <i class="tio-info-outined"></i> {{ translate('Where to get this information') }}
                </button>
            </div>
        </div>

        <nav class="tps-nav" aria-label="{{ translate('Push notification') }}">
            <div class="tps-nav__scroll">
                <a href="{{ route('admin.business-settings.fcm-index') }}" class="tps-nav__item">
                    <i class="tio-notifications-on-outlined"></i>
                    <span>{{ translate('Push notification') }}</span>
                </a>
                <a href="{{ route('admin.business-settings.fcm-config') }}" class="tps-nav__item is-active" aria-current="page">
                    <i class="tio-settings-outlined"></i>
                    <span>{{ translate('Firebase Configuration') }}</span>
                </a>
            </div>
        </nav>

        <div class="tps-card">
            <div class="tps-card__head">
                <span class="tps-card__brand"><img src="{{asset('public/assets/admin/img/outline/firebase.svg')}}" alt=""></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Firebase credentials') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Copy these from your Firebase project settings. Push notifications are sent through this project.') }}</p>
                </div>
            </div>
            <form action="{{getEnvMode()!='demo'?route('admin.business-settings.update-fcm'):'javascript:'}}" method="post"
                enctype="multipart/form-data">
                @csrf
                <div class="tps-card__body">
                    @php($serviceFileContent = \App\CentralLogics\Helpers::get_business_settings('push_notification_service_file_content'))
                    <div class="form-group">
                        <label class="input-label">{{translate('Service file content')}}
                            <i class="tio-info cursor-pointer" data-toggle="tooltip" data-placement="top"
                               title="{{ translate('select and copy all the service file content and add here') }}">
                            </i>
                        </label>
                        <textarea name="push_notification_service_file_content" class="form-control" rows="15"
                                  required>{{getEnvMode()!='demo'?($serviceFileContent?json_encode($serviceFileContent):''):''}}</textarea>
                    </div>
                    <div class="form-group">
                        <label class="input-label" for="apiKey">{{translate('messages.Api key')}}</label>
                        <div class="d-flex">
                            <input type="text" id="apiKey" value="{{$fcm_credentials['apiKey']??''}}"
                                name="apiKey" class="form-control" placeholder="{{ translate('Ex') . ': ' . 'abcd1234efgh5678ijklmnop90qrstuvwxYZ' }}">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-lg-4 col-sm-6">
                            @php($project_id=\App\Models\BusinessSetting::where('key','fcm_project_id')->first())
                            <div class="form-group">
                                <label class="input-label" for="projectId">{{translate('FCM Project ID')}}</label>
                                <div class="d-flex">
                                    <input id="projectId" type="text" value="{{$project_id->value??''}}"
                                        name="projectId" class="form-control" placeholder="{{ translate('Ex') . ': ' . 'my-awesome-app-12345' }}">
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-4 col-sm-6">
                            <div class="form-group">
                                <label  class="input-label" for="authDomain">{{translate('messages.Auth domain')}}</label>
                                <div class="d-flex">
                                    <input id="authDomain" type="text" value="{{$fcm_credentials['authDomain']??''}}"
                                        name="authDomain" class="form-control" placeholder="{{ translate('Ex') . ': ' . 'my-awesome-app.firebase.com' }}">
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-4 col-sm-6">
                            <div class="form-group">
                                <label class="input-label" for="storageBucket">{{translate('messages.Storage bucket')}}</label>
                                <div class="d-flex">
                                    <input id="storageBucket" type="text" value="{{$fcm_credentials['storageBucket']??''}}"
                                        name="storageBucket" class="form-control" placeholder="{{ translate('Ex') . ': ' . 'my-awesome-app.apps.com' }}">
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-4 col-sm-6">
                            <div class="form-group">
                                <label class="input-label" for="messagingSenderId">{{translate('messages.Messaging sender id')}}</label>
                                <div class="d-flex">
                                    <input id="messagingSenderId" type="text" value="{{$fcm_credentials['messagingSenderId'] ?? ''}}"
                                        name="messagingSenderId" class="form-control" placeholder="{{ translate('Ex') . ': 1234567890' }}">
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-4 col-sm-6">
                            <div class="form-group">
                                <label class="input-label" for="appId">{{translate('messages.App id')}}</label>
                                <div class="d-flex">
                                    <input id="appId" type="text" value="{{$fcm_credentials['appId']??''}}"
                                        name="appId" class="form-control" placeholder="{{ translate('Ex') . ': 9876543210' }}">
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-4 col-sm-6">
                            <div class="form-group">
                                <label class="input-label" for="measurementId">{{translate('messages.Measurement ID')}}</label>
                                <div class="d-flex">
                                    <input id="measurementId" type="text" value="{{$fcm_credentials['measurementId']??''}}"
                                        name="measurementId" class="form-control" placeholder="{{ translate('Ex') . ': ' . 'F-12345678' }}">
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-8 col-sm-12">
                            <div class="form-group">
                                <label class="input-label" for="vapidKey">{{translate('Web Push VAPID Key')}}
                                    <i class="tio-info cursor-pointer" data-toggle="tooltip" data-placement="top"
                                       title="{{ 'Firebase Console → Project Settings → Cloud Messaging → Web configuration → Web Push certificates → Key pair' }}">
                                    </i>
                                </label>
                                <div class="d-flex">
                                    <input id="vapidKey" type="text" value="{{$fcm_credentials['vapidKey']??''}}"
                                        name="vapidKey" class="form-control" placeholder="{{ translate('Required for storefront web push') }} ({{ translate('Ex') }}: BIYqKZ2ZlXRJ...)">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="tps-card__foot">
                    <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{translate('messages.Reset')}}</button>
                    <button type="{{getEnvMode()!='demo'?'submit':'button'}}" class="btn btn--primary min-w-120px call-demo"><i class="tio-save"></i> {{ translate('Save information') }}</button>
                </div>
            </form>
        </div>

        <div class="modal fade" id="firebase-modal">
            <div class="modal-dialog status-warning-modal">
                <div class="modal-content">
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal">
                            <span aria-hidden="true" class="tio-clear"></span>
                        </button>
                    </div>
                    <div class="modal-body pb-5 pt-0">
                        <div class="single-item-slider owl-carousel">
                            <div class="item">
                                <div class="mb-20">
                                    <div class="text-center">
                                        <img src="{{asset('/public/assets/admin/img/firebase/slide-1.png')}}" alt="" class="mb-20">
                                        <h5 class="modal-title">{{translate('Go to Firebase Console')}}</h5>
                                    </div>
                                    <ul>
                                        <li>
                                            {{translate('Open your web browser and go to the Firebase Console')}}
                                            <a href="#" class="text--underline">
                                                (https://console.firebase.google.com/)
                                            </a>
                                        </li>
                                        <li>
                                            {{translate("Select the project for which you want to configure FCM from the Firebase Console dashboard.")}}
                                        </li>
                                    </ul>
                                </div>
                            </div>
                            <div class="item">
                                <div class="mb-20">
                                    <div class="text-center">
                                        <img src="{{asset('/public/assets/admin/img/firebase/slide-2.png')}}" alt="" class="mb-20">
                                        <h5 class="modal-title">{{translate('Navigate to Project Settings')}}</h5>
                                    </div>
                                    <ul>
                                        <li>
                                            {{translate('In the left-hand menu, click on the "Settings" gear icon, and then select "Project settings" from the dropdown.')}}
                                        </li>
                                        <li>
                                            {{translate('In the Project settings page, click on the "Cloud Messaging" tab from the top menu.')}}
                                        </li>
                                    </ul>
                                </div>
                            </div>
                            <div class="item">
                                <div class="mb-20">
                                    <div class="text-center">
                                        <img src="{{asset('/public/assets/admin/img/firebase/slide-3.png')}}" alt="" class="mb-20">
                                        <h5 class="modal-title">{{translate('Obtain All The Information Asked!')}}</h5>
                                    </div>
                                    <ul>
                                        <li>
                                            {{translate('In the Firebase Project settings page, click on the "General" tab from the top menu.')}}
                                        </li>
                                        <li>
                                            {{translate('Under the "Your apps" section, click on the "Web" app for which you want to configure FCM.')}}
                                        </li>
                                        <li>
                                            {{translate('Then Obtain API Key, FCM Project ID, Auth Domain, Storage Bucket, Messaging Sender ID.')}}
                                        </li>
                                    </ul>
                                    <p>
                                        {{translate('Keep these credentials secure and follow the Firebase and FCM terms.')}}
                                    </p>
                                    <div class="btn-wrap">
                                        <button type="submit" class="btn btn--primary w-100" data-dismiss="modal" data-toggle="modal" data-target="#firebase-modal-2"><i class="tio-checkmark-circle-outlined"></i> {{translate('Got it')}}</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-center">
                            <div class="slide-counter"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>
@endsection


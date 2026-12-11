<div class="card-header">
    <div class="fd-head">
        <span class="fd-head__icon"><i class="tio-filter-list"></i></span>
        <span class="fd-head__text">
            <span class="fd-head__title">{{ $fd_title }}</span>
        </span>
    </div>

    <span class="fd-head__count" data-fd-count
          data-fd-count-label="{{ translate('messages.Active') }}"></span>

    <a href="javascript:;" class="fd-close filter-button-hide" role="button"
       aria-label="{{ translate('messages.Close') }}">
        <i class="tio-clear"></i>
    </a>
</div>

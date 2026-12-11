{{--
    What the reload-captcha endpoint returns: the inside of the captcha row, which the page
    drops back into it. Rendering the same partial the row was built from is what keeps a
    reloaded captcha looking identical to the one it replaced.
--}}
@include('admin-views.partials._captcha_field')

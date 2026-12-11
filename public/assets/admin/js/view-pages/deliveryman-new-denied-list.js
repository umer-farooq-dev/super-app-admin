"use strict";
$('.request-alert').on('click', function(){
    let url = $(this).data('url');
    let message = $(this).data('message');
    request_alert(url, message);
})

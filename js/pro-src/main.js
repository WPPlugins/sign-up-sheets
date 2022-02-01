jQuery(document).ready(function ($) {

    // Validation for task checkboxes
    $("#sus_form input[type=submit]").click(function (e) {
        if (jQuery("#sus_form input:checkbox:checked").length > 0) {
            return true;
        } else {
            alert("No boxes are checked.");
            e.preventDefault();
            return false;
        }
    });

    // Spot Lock
    var dlssusRemaining = 0;
    var dlssusLockCountdown;

    if ($('#dls-sus-spot-lock-remaining').length != 0) {
        checkSpotLockTimeRemaining(); // This will run on page load
        var dlssusAjaxLockCheck = setInterval(function () {
            //checkSpotLockTimeRemaining(); // this will run after every X seconds
        }, 30 * 1000);
    }

    function checkSpotLockTimeRemaining() {
        var data = {
            task_id: $.getUrlVar('task_id'),
            doing_ajax: 1
        };
        $.get(window.location.pathname, data, function (response) {
            if (!response.valid || response.remaining <= 0) {
                dlssusDisplayLockExpiredMsg();
                clearInterval(dlssusAjaxLockCheck);
                clearInterval(dlssusLockCountdown);
            } else {
                $('#dls-sus-spot-lock-remaining').html(dlssusLockRemainingFormat(response.remaining));
                dlssusRemaining = response.remaining;
                clearInterval(dlssusLockCountdown);
                dlssusStartLockCountdown();
            }
        });
    }

    function dlssusStartLockCountdown() {
        dlssusLockCountdown = setInterval(function () {
            dlssusRemaining--;
            if (dlssusRemaining <= 0) {
                dlssusDisplayLockExpiredMsg();
                clearInterval(dlssusLockCountdown);
            }
            $('#dls-sus-spot-lock-remaining').html(dlssusLockRemainingFormat(dlssusRemaining));
        }, 1000);
    }

    function dlssusLockRemainingFormat(remainingSeconds) {
        var seconds = remainingSeconds % 60;
        var minutes = Math.floor(remainingSeconds / 60);
        var hours = Math.floor(minutes / 60);
        minutes %= 60;
        hours %= 60;

        var hoursOut = (hours) ? hours + 'h ' : '';
        var minutesOut = (hours || minutes) ? minutes + 'm ' : '';
        var secondsOut = (hours || minutes || seconds) ? seconds + 's' : '';
        return "Expires in... " + hoursOut + " " + minutesOut + " " + secondsOut;
    }

    // Change count down to expired
    function dlssusDisplayLockExpiredMsg() {
        $('#dls-sus-spot-lock-remaining').parent().html('Lock expired. You may still submit this form and ' +
                'your signup will be added if there are available spots. If you need more time, you can refresh ' +
                'this page to put a lock on a spot again.')
            .parent().removeClass('dlsntc-info').addClass('dlsntc-warn');
    }

});
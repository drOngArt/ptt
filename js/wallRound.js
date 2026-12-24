function checkResults (){
    location.reload();
     $('html, body').scrollTop(0);

    $(window).on('load', function() {
    setTimeout(function(){
        $('html, body').scrollTop(0);
    }, 0);
 });
}

function resetWallScroll() {
    window.scrollTo(0, 0);

    $('.wall-left, .wall-right, .wall-content').scrollTop(0);
}

window.addEventListener('pageshow', function () {
    resetWallScroll();

    if (document.fonts) {
        document.fonts.ready.then(resetWallScroll);
    }
});

$( document ).ready(function() {   
   setInterval(checkResults, parseInt(wallRefreshTimer));    
});


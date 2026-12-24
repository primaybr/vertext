document.addEventListener('click', function (e) {
    var a = e.target.closest('a');
    if (a) e.preventDefault();
}, true);

(function () {
    try {
        var t = localStorage.getItem('vtx-admin-theme');
        if (!t) {
            var legacy = localStorage.getItem('phuse-theme');
            if (legacy) {
                // Truly dead after this - phuse-theme has no other legitimate
                // owner, safe to consume + delete.
                localStorage.setItem('vtx-admin-theme', legacy);
                localStorage.removeItem('phuse-theme');
                t = legacy;
            } else {
                // One-time best-effort inheritance of whatever this admin had
                // toggled before the admin/frontend key split - READ ONLY, never
                // delete 'vtx-theme': it's the frontend's own key now, and this
                // same browser profile may also be a site visitor.
                var frontend = localStorage.getItem('vtx-theme');
                if (frontend) {
                    localStorage.setItem('vtx-admin-theme', frontend);
                    t = frontend;
                }
            }
        }
        // Nothing chosen yet: follow the system, without storing it as a choice
        if (!t && window.matchMedia('(prefers-color-scheme: dark)').matches) t = 'dark';
        if (t) document.documentElement.setAttribute('data-theme', t);
    } catch (e) {}
})();

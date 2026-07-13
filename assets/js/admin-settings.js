(function () {
    var key = 'devawbrentbkSettingsActiveTab';
    var tabs = document.querySelectorAll('[data-devawbrentbk-settings-tab]');
    var panels = document.querySelectorAll('[data-devawbrentbk-settings-panel]');

    function activate(tab) {
        if (tab !== 'frontend') {
            tab = 'general';
        }

        tabs.forEach(function (link) {
            var active = link.getAttribute('data-devawbrentbk-settings-tab') === tab;
            link.classList.toggle('nav-tab-active', active);
        });

        panels.forEach(function (panel) {
            var active = panel.getAttribute('data-devawbrentbk-settings-panel') === tab;
            panel.classList.toggle('is-active', active);
        });

        try {
            window.localStorage.setItem(key, tab);
        } catch (e) {
            // localStorage can be unavailable in strict browser privacy modes.
        }
    }

    tabs.forEach(function (link) {
        link.addEventListener('click', function (event) {
            event.preventDefault();
            activate(link.getAttribute('data-devawbrentbk-settings-tab'));
        });
    });

    var hash = window.location.hash === '#devawbrentbk-settings-frontend' ? 'frontend' : '';
    var stored = '';

    try {
        stored = window.localStorage.getItem(key) || '';
    } catch (e) {
        // localStorage can be unavailable in strict browser privacy modes.
    }

    activate(hash || stored || 'general');
}());

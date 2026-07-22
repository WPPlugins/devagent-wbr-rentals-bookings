(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var activeTab = document.querySelector('[data-devawbrentbk-settings-tab].nav-tab-active');
        if (activeTab) {
            activeTab.setAttribute('aria-current', 'page');
        }
    });
}());

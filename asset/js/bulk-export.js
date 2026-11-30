'use strict';

document.addEventListener('click', function (event) {
    const summary = event.target.closest('summary.bulk-export-summary');
    if (summary) {
        summary.setAttribute('aria-expanded', summary.getAttribute('aria-expanded') === 'true' ? 'false' : 'true');
    }
});

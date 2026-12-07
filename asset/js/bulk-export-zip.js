'use strict';

/**
 * Check the zip before the download: display the error, or ask to confirm with
 * the number and the size of the files.
 *
 * Requires common-dialog.js.
 */
(function () {

    document.addEventListener('click', function (event) {
        const link = event.target.closest('a.download-zip');
        if (!link || typeof CommonDialog === 'undefined') {
            return;
        }
        event.preventDefault();

        fetch(link.href, {
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then((response) => response.json())
            .then(function (json) {
                const message = json.message || (json.data && json.data.message) || '';
                if (json.status !== 'success') {
                    CommonDialog.dialogAlert({ message: message });
                    return;
                }
                CommonDialog.dialogConfirm({ message: message })
                    .then(function (confirmed) {
                        if (confirmed) {
                            window.location.href = (json.data && json.data.url) || link.href;
                        }
                    });
            })
            // Without check, the server displays the error page if needed.
            .catch(() => window.location.href = link.href);
    });

})();

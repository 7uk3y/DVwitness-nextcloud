document.addEventListener('DOMContentLoaded', function () {
    if (window.location.search.includes('api_key=') || window.location.search.includes('pro_upgraded=')) {
        window.history.replaceState({}, document.title, window.location.pathname);
    }

    document.getElementById('deepvault_ui_visibility')?.addEventListener('change', function () {
        const row = document.getElementById('deepvault-groups-row');
        if (row) row.style.display = this.value === 'groups' ? '' : 'none';
    });

    document.getElementById('deepvault-activate-trial')?.addEventListener('click', function () {
        const btn = this;
        const status = document.getElementById('deepvault-trial-status');
        const endpointInput = document.getElementById('deepvault_api_endpoint');
        const keyInput = document.getElementById('deepvault_api_key');
        const url = btn.getAttribute('data-url');
        if (!url) return;

        btn.disabled = true;
        status.style.color = '#0066cc';
        status.innerText = 'Provisioning trial key...';

        const body = new FormData();
        body.append('apiEndpoint', endpointInput ? endpointInput.value : '');

        fetch(url, {
            method: 'POST',
            body: body,
            headers: { 'requesttoken': OC.requestToken }
        })
        .then(res => res.json())
        .then(data => {
            btn.disabled = false;
            if (data.error || !data.apiKey) {
                status.style.color = 'red';
                status.innerText = '✖ ' + (data.error || 'Activation failed');
                return;
            }
            if (keyInput) keyInput.value = data.apiKey;
            status.style.color = 'green';
            status.innerText = '✔ Trial activated & API key saved!';
        })
        .catch(err => {
            btn.disabled = false;
            status.style.color = 'red';
            status.innerText = '✖ ' + err.message;
        });
    });

    document.getElementById('deepvault-upgrade-pro')?.addEventListener('click', function () {
        const btn = this;
        const status = document.getElementById('deepvault-trial-status');
        const endpointInput = document.getElementById('deepvault_api_endpoint');
        const url = btn.getAttribute('data-url');
        if (!url) return;

        btn.disabled = true;
        status.style.color = '#0066cc';
        status.innerText = 'Redirecting to Stripe Checkout...';

        const body = new FormData();
        body.append('apiEndpoint', endpointInput ? endpointInput.value : '');
        body.append('returnUrl', window.location.href.split('?')[0]);

        fetch(url, {
            method: 'POST',
            body: body,
            headers: { 'requesttoken': OC.requestToken }
        })
        .then(res => res.json())
        .then(data => {
            if (data.checkoutUrl) {
                window.location.href = data.checkoutUrl;
            } else {
                btn.disabled = false;
                status.style.color = 'red';
                status.innerText = '✖ ' + (data.error || 'Checkout failed');
            }
        })
        .catch(err => {
            btn.disabled = false;
            status.style.color = 'red';
            status.innerText = '✖ ' + err.message;
        });
    });

    document.getElementById('deepvault-form')?.addEventListener('submit', function (e) {
        e.preventDefault();
        const status = document.getElementById('deepvault-save-status');
        status.style.color = '#0066cc';
        status.innerText = 'Saving...';

        fetch(this.action, {
            method: 'POST',
            body: new FormData(this),
            headers: { 'requesttoken': OC.requestToken }
        })
        .then(res => res.json())
        .then(() => {
            status.style.color = 'green';
            status.innerText = '✔ Saved successfully!';
            setTimeout(() => { status.innerText = ''; }, 4000);
        })
        .catch(err => {
            status.style.color = 'red';
            status.innerText = '✖ Error saving: ' + err.message;
        });
    });
});

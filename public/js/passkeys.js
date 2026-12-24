// RelaRiC - passkeys and security keys in the browser (openric/relaric#41): asks the server for the options, lets the
// browser make or use the credential, and sends what it gives back. Binary values travel as base64url.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
(function () {
    'use strict';
    var bytes = function (s) { s = s.replace(/-/g, '+').replace(/_/g, '/'); while (s.length % 4) { s += '='; } return Uint8Array.from(atob(s), function (c) { return c.charCodeAt(0); }); };
    var text = function (buffer) { var s = ''; new Uint8Array(buffer).forEach(function (b) { s += String.fromCharCode(b); }); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); };
    var post = function (form, url, body) {
        var token = form.querySelector('[name="_token"]');
        return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token ? token.value : '' }, body: JSON.stringify(body || {}) })
            .then(function (r) { return r.json().then(function (j) { if (!r.ok) { throw new Error(j.error || j.message || r.statusText); } return j; }); });
    };
    var say = function (form, message) { var out = form.querySelector('[data-passkey-status]'); if (out) { out.textContent = message; } };

    document.querySelectorAll('form[data-passkey]').forEach(function (form) {
        if (!window.PublicKeyCredential) { say(form, form.dataset.unsupported); form.querySelector('button').disabled = true; return; }
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            say(form, form.dataset.waiting);
            var create = form.dataset.passkey === 'create';
            var name = form.querySelector('[name="name"]');
            post(form, form.dataset.options).then(function (o) {
                var k = o.publicKey;
                k.challenge = bytes(k.challenge);
                if (create) {
                    k.user.id = bytes(k.user.id);
                    (k.excludeCredentials || []).forEach(function (c) { c.id = bytes(c.id); });
                    return navigator.credentials.create({ publicKey: k });
                }
                (k.allowCredentials || []).forEach(function (c) { c.id = bytes(c.id); });
                return navigator.credentials.get({ publicKey: k });
            }).then(function (credential) {
                var r = credential.response;
                var response = create
                    ? { clientDataJSON: text(r.clientDataJSON), attestationObject: text(r.attestationObject) }
                    : { id: text(credential.rawId), clientDataJSON: text(r.clientDataJSON), authenticatorData: text(r.authenticatorData), signature: text(r.signature) };
                return post(form, form.action, create ? { name: name.value, response: response } : { response: response });
            }).then(function (done) { window.location.assign(done.redirect); })
              .catch(function (error) { say(form, (form.dataset.failed || '') + ' ' + error.message); });
        });
    });
})();

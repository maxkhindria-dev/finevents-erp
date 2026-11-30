// Passkey / security key prompts for FinEvents ERP. Talks to /passkeys/* with
// small JSON calls; the server checks everything (challenge, site, PIN, signature).

const b64urlToBytes = (value) => {
    const base64 = value.replace(/-/g, '+').replace(/_/g, '/');
    const padded = base64 + '='.repeat((4 - (base64.length % 4)) % 4);
    return Uint8Array.from(atob(padded), (c) => c.charCodeAt(0));
};

const bytesToB64url = (buffer) => {
    const bytes = new Uint8Array(buffer);
    let binary = '';
    bytes.forEach((b) => { binary += String.fromCharCode(b); });
    return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
};

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

async function post(url, body = {}) {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
        body: JSON.stringify(body),
    });
    const data = await response.json().catch(() => ({}));
    return { ok: response.ok, data };
}

const toCreationOptions = (json) => {
    if (window.PublicKeyCredential?.parseCreationOptionsFromJSON) {
        return PublicKeyCredential.parseCreationOptionsFromJSON(json);
    }
    return {
        ...json,
        challenge: b64urlToBytes(json.challenge),
        user: { ...json.user, id: b64urlToBytes(json.user.id) },
        excludeCredentials: (json.excludeCredentials ?? []).map((c) => ({ ...c, id: b64urlToBytes(c.id) })),
    };
};

const toRequestOptions = (json) => {
    if (window.PublicKeyCredential?.parseRequestOptionsFromJSON) {
        return PublicKeyCredential.parseRequestOptionsFromJSON(json);
    }
    return {
        ...json,
        challenge: b64urlToBytes(json.challenge),
        allowCredentials: (json.allowCredentials ?? []).map((c) => ({ ...c, id: b64urlToBytes(c.id) })),
    };
};

const credentialToJson = (credential) => {
    if (typeof credential.toJSON === 'function') {
        return JSON.stringify(credential.toJSON());
    }
    const r = credential.response;
    const response = { clientDataJSON: bytesToB64url(r.clientDataJSON) };
    if (r.attestationObject) {
        response.attestationObject = bytesToB64url(r.attestationObject);
        response.transports = typeof r.getTransports === 'function' ? r.getTransports() : [];
    } else {
        response.authenticatorData = bytesToB64url(r.authenticatorData);
        response.signature = bytesToB64url(r.signature);
        if (r.userHandle) response.userHandle = bytesToB64url(r.userHandle);
    }
    return JSON.stringify({ id: credential.id, rawId: bytesToB64url(credential.rawId), type: credential.type, response });
};

function showMessage(text) {
    const box = document.getElementById('passkey-message');
    if (box) { box.textContent = text; box.classList.remove('d-none'); }
}

async function registerKey(button) {
    button.disabled = true;
    try {
        const options = await post('/passkeys/register/options');
        if (!options.ok) throw new Error('Could not start. Please reload the page.');
        const credential = await navigator.credentials.create({ publicKey: toCreationOptions(options.data) });
        const name = document.getElementById('passkey-name')?.value ?? '';
        const result = await post('/passkeys/register', { credential: credentialToJson(credential), name });
        if (!result.ok) throw new Error(result.data.message ?? 'That key could not be registered.');
        window.location.assign(result.data.redirect);
    } catch (error) {
        showMessage(error?.name === 'NotAllowedError' ? 'The key prompt was cancelled or timed out. Please try again.' : (error?.message ?? 'Something went wrong.'));
        button.disabled = false;
    }
}

async function useKey(button) {
    button.disabled = true;
    try {
        const options = await post('/passkeys/authenticate/options');
        if (!options.ok) throw new Error('Could not start. Please reload the page.');
        const credential = await navigator.credentials.get({ publicKey: toRequestOptions(options.data) });
        const result = await post('/passkeys/authenticate', { credential: credentialToJson(credential) });
        if (!result.ok) throw new Error(result.data.message ?? 'That key wasn\'t accepted.');
        window.location.assign(result.data.redirect);
    } catch (error) {
        showMessage(error?.name === 'NotAllowedError' ? 'The key prompt was cancelled or timed out. Please try again.' : (error?.message ?? 'Something went wrong.'));
        button.disabled = false;
    }
}

document.addEventListener('DOMContentLoaded', () => {
    if (!window.PublicKeyCredential) {
        showMessage('This browser does not support passkeys. Please use an up-to-date Chrome, Edge, Safari or Firefox.');
        return;
    }
    document.getElementById('passkey-register')?.addEventListener('click', (e) => registerKey(e.currentTarget));
    document.getElementById('passkey-use')?.addEventListener('click', (e) => useKey(e.currentTarget));
});

---
title: Two-factor sign-in and single sign-on
category: Administration
order: 40
staff: true
routes: two-factor.*, passkeys.*, sign-in-settings.*
adapted_from: mfa-otp.md
---

# Two-factor sign-in and single sign-on

## Two-factor sign-in

A password can be guessed or stolen. Two-factor sign-in asks, after the password, for a six-digit code from an authenticator app on your phone, such as Google Authenticator, Microsoft Authenticator or Aegis, so a stolen password alone is not enough.

**Setting it up.** Under your account, **Two-factor sign-in** (`/account/two-factor`): scan the QR code with your app, type the code it shows to confirm, and keep the **recovery codes** somewhere safe. Each recovery code works once, in place of a code from the app, if you lose your phone.

**Signing in.** After your password, type the code your app shows. A code works for a short while and only once.

**Lost phone and codes.** An administrator can turn two-factor sign-in off for your account, which also removes its passkeys; you set it up again at your next sign-in if it is required.

## Passkeys and security keys

A passkey on your phone or computer (Windows Hello, Touch ID, an Android or iPhone passkey), or a security key you plug in or tap, such as a YubiKey, can be your second factor instead of the app's codes, or as well as them.

**Adding one.** Under **Two-factor sign-in**, give it a name you will recognise, such as *Office YubiKey*, and choose **Add a passkey or security key**; then do what your browser or key asks. You may add several, for example a key for the office and your phone. If it is your first second factor, you get **recovery codes** as with the app: keep them safe.

**Signing in.** After your password, choose **Use a passkey or security key** and touch the key or unlock the device. The code box is still there if you would rather use the app or a recovery code.

**Removing one.** Each passkey is listed with when it was added and last used; **Remove** takes it away. If your institution requires a second factor, the last one cannot be removed until you have added another passkey or set up the app.

RelaRiC keeps only each passkey's public key and its identifier, which cannot sign anyone in on their own. A passkey works on the address where it was added: one added at your institution's RelaRiC address does not work at another. Every passkey added, used or removed is in the audit trail. Signing in through your institution's own sign-in uses that sign-in's second factor, not these.

## The institution's policy

**Sign-in settings** (`/sign-in-settings`, for those who manage accounts) sets who must use it:

| Policy | Who |
|---|---|
| Off | Nobody is asked |
| Optional | Anyone may set it up |
| Required for administrators | Those who administer the institution must |
| Required | Everyone must |

Where it is required, a person who has not set it up has some days to do so, as the institution sets, before they can do nothing else. A security classification level can also require it before its records are read.

## Single sign-on

An institution that has its own identity provider, such as Microsoft Entra ID, Google Workspace, Keycloak or any OpenID Connect provider, can let its staff sign in with it. Under **Identity providers**, **Add an identity provider**: its issuer address, client ID and secret (kept encrypted and never shown), the scopes it needs, and the name on the button, after *Sign in with*.

Choose **how a sign-in finds its account**: by verified e-mail, which links an existing account the first time it signs in; or by the provider's subject, which links only accounts approved from a request. A sign-in that matches no account can become a request for one.

Roles can follow the provider: name the claim that holds them, such as `roles`, and which role each value gives. Roles are added at each sign-in, never taken away.

### SAML 2.0, for SAFIRE and Shibboleth

From 2.0.0 an identity provider can also speak SAML 2.0, which is what SAFIRE, the South African identity federation, and other Shibboleth federations use. Choose **SAML 2.0** as the protocol and paste the identity provider's metadata (XML): for SAFIRE, the metadata of the SAFIRE hub; for a single Shibboleth identity provider, its own. RelaRiC reads the provider's entity ID, its single sign-on address and its signing certificate from it. If the metadata names more than one identity provider, give the entity ID to use.

Once the provider is saved, its settings show this installation's own metadata address. Register that with the identity provider or the federation; it names the address the provider sends people back to.

By default a SAML sign-in is known by its NameID, finds its e-mail in `mail` and its name in `displayName`. Federations usually send a NameID that changes at every sign-in, so set **Attribute naming the person** to `eduPersonPrincipalName` (or another stable attribute the provider releases). Roles can come from an attribute such as `eduPersonEntitlement` or `eduPersonAffiliation`, mapped as for OpenID Connect. Attributes can be named by their names or their `urn:oid:` forms.

RelaRiC accepts only assertions signed with the certificate in the metadata, meant for this installation, answering the sign-in this browser started, and once. An answer that carries a document type (DOCTYPE) is refused like any other it does not accept: the person sees "The provider's answer was not accepted" with the reason, never an error page. When the provider changes its certificate, paste its new metadata. RelaRiC does not sign its requests and does not take encrypted assertions; SAFIRE and Shibboleth accept that.

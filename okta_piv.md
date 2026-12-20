# Okta OIDC and PIV Sign-In

The application supports Okta single sign-on using OpenID Connect (OIDC) Authorization Code flow with PKCE. Okta authenticates the user and enforces PIV through its application sign-on policy. The application does not read or validate smart-card certificates itself.

Only active application accounts created by an administrator with **Okta OIDC** authentication type can sign in. The verified Okta email claim must match the account email. Local and LDAP accounts continue to use their existing sign-in methods.

## Requirements

- An Okta organization with an OIDC Web Application integration.
- HTTPS enabled for the public application URL. The callback URI must use HTTPS and match the Okta registration exactly.
- PHP cURL and Composer dependencies installed. Native installations run `composer install --no-dev --optimize-autoloader`; Docker builds install the locked dependencies.
- An Okta sign-on policy that requires the organization's approved PIV authenticator for every user assigned to this application.

## Configure the Okta application

1. In the Okta Admin Console, create an **OIDC Web Application** integration.
2. Enable the Authorization Code grant. Use a confidential client with a client secret.
3. Add the exact sign-in redirect URI, for example:

   ```text
   https://utest.ricernet.com/inventory/okta_callback.php
   ```

4. Assign only the users or groups authorized to use IT Inventory.
5. Apply an app sign-on/authenticator policy that requires PIV. Ensure no weaker sign-in rule also grants access to the application. Test this policy with an assigned user.
6. Make the `openid`, `email`, and `profile` scopes available. Ensure the ID token includes `sub`, `email`, `email_verified`, and `nonce`; the application rejects unverified or incomplete identities.
7. Record the issuer URL, client ID, and client secret. Use the issuer shown by the authorization server, commonly:

   ```text
   https://your-okta-domain/oauth2/default
   ```

   If using a custom authorization server, use that server's exact issuer URL.

## Configure the application

Set these values in the protected native environment file or Docker Compose `.env` file:

```ini
OKTA_ENABLED=true
OKTA_ISSUER=https://your-okta-domain/oauth2/default
OKTA_CLIENT_ID=your-client-id
OKTA_CLIENT_SECRET="your-client-secret"
OKTA_REDIRECT_URI=https://utest.ricernet.com/inventory/okta_callback.php
SESSION_COOKIE_SECURE=true
```

For native installs, `config/database.php` loads `/etc/it-inventory/it-inventory.env` automatically; ensure the PHP service account can read it. Keep the file outside the web root and never commit client secrets. `ITINVENTORY_ENV_FILE` can select a different path.

For Docker, set the same Okta values in the project `.env` and rebuild/recreate the app container. Keep the container port private behind a TLS-enabled reverse proxy.

## Migrate and provision users

Fresh databases include the Okta authentication type. For an existing installation, back up the database and apply the migration:

```bash
mysql -u inventory_user -p it_inventory < sql/migrations/2026-12-20-add-okta-auth-type.sql
```

An administrator then opens **User Management → Add User**, selects **Okta OIDC**, and creates an active account with the user's verified Okta email address and appropriate application role/groups. The application does not auto-provision accounts or assign roles from Okta claims.

## Verify sign-in

1. Open `https://your-host/inventory/login.php` and select **Sign in with Okta**.
2. Complete the Okta flow using PIV.
3. Confirm an active, pre-provisioned Okta account reaches the dashboard.
4. Confirm an unassigned user or an account with an unverified/different email is denied.
5. Confirm local administrator sign-in remains available for recovery.

The application logout ends its local session; it does not terminate the user's Okta session.

## Troubleshooting

- **Redirect URI mismatch:** the Okta redirect URI and `OKTA_REDIRECT_URI` must match exactly, including HTTPS, host, and `/inventory` path.
- **OIDC discovery/token errors:** verify `OKTA_ISSUER`, client credentials, server clock, outbound HTTPS access, and trusted CA certificates.
- **Account not authorized:** verify the account is active, uses **Okta OIDC** authentication type, and has the same email as the verified Okta claim.
- **Missing authentication type in database:** apply the migration above before enabling Okta.
- **PIV not prompted:** review the Okta app assignment and sign-on/authenticator policies. PIV enforcement is controlled by Okta, not by the application's local settings.

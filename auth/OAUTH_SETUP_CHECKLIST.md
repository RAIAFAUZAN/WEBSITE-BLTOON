# OAuth Setup Checklist for BLToon

Use this checklist to activate Google and X login for local development.

Local login URL:

`http://127.0.0.1:8080/website%20pkl/auth/login.php`

Redirect URI for Google:

`http://127.0.0.1:8080/website%20pkl/auth/oauth_callback.php?provider=google`

Redirect URI for X/Twitter:

`http://127.0.0.1:8080/website%20pkl/auth/oauth_callback.php?provider=twitter`

## 1. Local project

- Open the project from `127.0.0.1`, not `localhost`.
- Fill `auth/oauth_credentials.local.php`.
- Keep each redirect URI exactly the same in the file and in the provider console.

## 2. Google Cloud Console

Open:

`https://console.cloud.google.com/`

Check one by one:

- Create or select a project.
- Open `Google Auth platform`.
- Open `Branding`.
- Fill `App name`.
- Fill `User support email`.
- Save.
- Open `Audience`.
- Choose `External` for personal account testing.
- Add your Gmail as `Test user`.
- Save.
- Open `Clients`.
- Create a new OAuth client.
- Select `Web application`.
- Add this exact redirect URI:
  `http://127.0.0.1:8080/website%20pkl/auth/oauth_callback.php?provider=google`
- Copy the `Client ID`.
- Copy the `Client secret`.
- Paste both into `auth/oauth_credentials.local.php`.

## 3. X Developer Console

Open:

`https://developer.x.com/`

Check one by one:

- Create or select an app/project.
- Open app settings.
- Enable `OAuth 2.0`.
- Select app type `Web App`.
- Make sure the app has a `Client ID` and `Client Secret`.
- Add this exact callback URL:
  `http://127.0.0.1:8080/website%20pkl/auth/oauth_callback.php?provider=twitter`
- Save settings.
- Copy the `Client ID`.
- Copy the `Client Secret`.
- Paste both into `auth/oauth_credentials.local.php`.

## 4. Expected result

- Google button opens the Google consent screen.
- X button opens the X authorize screen.
- After approval, the user returns to BLToon and is logged in.

## 5. Quick troubleshooting

If Google shows `redirect_uri_mismatch`:

- Compare the redirect URI in Google Cloud Console with the one in `auth/oauth_credentials.local.php`.

If X shows `Callback URL not approved`:

- Compare the callback URL in X with the one in `auth/oauth_credentials.local.php`.
- Use `127.0.0.1`, not `localhost`.

If BLToon shows `State OAuth tidak valid`:

- Start and finish the OAuth flow on the same host.
- Do not mix `localhost` and `127.0.0.1`.
- Clear browser cookies for the site and try again.
# Spartrak_SocialLogin

"Continue with Google" for the Spartrak login modal. The button itself is the Figma one already in `Magento_Theme::html/login-modal.phtml`. This module gives it a backend.

## Why native and not WeltPixel_SocialLogin

WeltPixel's module was evaluated (`D:\2b-project\app\code\WeltPixel\SocialLogin`) and not used, for these reasons:

- **Performance.** It adds a block to every page and replaces the checkout authentication popup. It also ships its own CSS and fonts.
- **Design.** It ships its own UI, but the storefront already has the Figma button.
- **Dependencies.** It needs `WeltPixel_Backend` and bundles an old copy of the Google PHP client.
- **Customer model.** It knows nothing about the phone-based customers that `Spartrak_CustomerAuth` creates.

This module is a few classes on Magento's own HTTP client. It adds no JS and no CSS, and nothing loads on a page until the shopper clicks the button.

## Flow

1. `GET /social-auth/google/start`: opens an attempt with `state`, a PKCE S256 verifier and a `nonce`, kept in the session (`Model\OAuthState`). It then redirects to Google. The return page is the Referer, but only if it is this store's own origin.
2. Google redirects to `GET /social-auth/google/callback`. The `state` is checked once and must be under 10 minutes old. The code is then exchanged server-to-server, and the ID token's issuer, audience, expiry, nonce and subject are validated (`Model\Google\OAuthClient`).
3. `Model\AccountResolver` finds the customer:
   - First by a link made earlier. Links are keyed by Google's permanent `sub`, not by email.
   - Otherwise, by a **Google-verified** email on this website, which then gets linked.
   - Otherwise, it creates a customer through `AccountManagement`, with no password. The account is auto-confirmed, because Google has already verified the email.
4. The session starts through `Spartrak_CustomerAuth`'s `Authenticator::startSession()`. That regenerates the session id and fires `customer_login`, which merges the guest cart. `mage-cache-sessid` is then dropped so the header and minicart reload.

Links live in `spartrak_customer_social_link`, which has unique `(provider, subject)` and a cascade delete with the customer.

## Setup

1. In Google Cloud Console, go to APIs & Services > Credentials and create an OAuth client of type **Web application**.
2. Add one Authorized redirect URI **per store view**, for example:
   - `https://<host>/ar/social-auth/google/callback/`
   - `https://<host>/en/social-auth/google/callback/`
3. In the admin, go to Stores > Configuration > Customers > **Social Sign-in** > Google. Enable it and enter the Client ID and the Client Secret (the secret is stored encrypted).
4. Run `setup:upgrade` to create the table. Then flush the page cache, because the login modal is full-page cached.

Until step 3 is done, the button stays rendered as Figma's disabled control.

## After sign-in

- **Header and minicart.** The callback sets Magento's `section_data_clean` cookie, so `customer-data.js` reloads every private section on the next page. Without it, a GET redirect invalidates nothing and the header keeps its cached guest state. The cookie uses core's `web/cookie/cookie_domain`, the same domain `customer-data.js` uses when it clears it.
- **Phone number.** A Google account carries no phone, and on this store the phone is the account's identity: pickup orders are released against it and phone sign-in uses it. The shopper returns to the page they came from. When they open checkout without a phone, the login modal opens its "add your phone" step on the checkout page itself (`Spartrak_Checkout`'s `ViewModel\PhoneRequirement`). This step is **required**: it has no close button, and Escape and the backdrop do not dismiss it. They enter the number, the OTP is verified, and CustomerAuth's `phoneChange` saves it. Checkout then reloads with the phone in place.

## Known limits

- Until they add a phone, a Google-only customer cannot use phone + password sign-in (CustomerAuth).
- An existing phone-registered customer has a placeholder email, so Google cannot match them by email. Signing in with Google creates a separate account. Linking Google from the account page would be the follow-up for that case.

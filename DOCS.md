# DUTC Panel guide

DUTC Panel adds panel-wide extras to the Pelican panel: branding, your own CSS and JavaScript, email templates, an
email log, single sign-on from a billing system and 2FA rules.

Needs Pelican 1.0.0-rc.4 or a later 1.x. It works with any theme and works on its own.

## Install, update and uninstall

1. Go to Admin, Plugins and choose Import.
2. Pick `dutc-panel.zip`, then choose Install.

To update, import the newer zip the same way.

Uninstalling drops the add-on's own tables. This deletes your custom CSS and JavaScript, the Single Sign-On options,
the email header and footer, all email templates, the email log, any sign-in links and the 2FA start dates. Branding values are stored in
the panel's `.env` file, not in these tables.

## Settings

Go to Admin, Plugins, DUTC Panel, Settings. Values are saved to the panel's `.env` file. A part that is off is not
shown and does nothing. Its saved data is kept for when it is turned on again. A page that you turn on or off shows
from the next page load.

| Setting | .env name | Default | What it does |
| --- | --- | --- | --- |
| Branding | `DUTC_PANEL_BRANDING` | On | Off leaves Pelican's own name, logo and footer. |
| Theming (your own CSS and JavaScript) | `DUTC_PANEL_THEMING` | On | Shows Theming and loads your code. |
| Single Sign-On | `DUTC_PANEL_SSO` | On | Shows the page. Off also turns off the sign-on API and links. |
| E-mail templates | `DUTC_PANEL_EMAIL_TEMPLATES` | On | Off sends Pelican's own e-mails. |
| E-mail log | `DUTC_PANEL_EMAIL_LOG` | On | Shows Emails and logs each email sent. |
| Keep entries for (days) | `DUTC_EMAIL_LOG_DAYS` | 30 | How long the log is kept. 1 to 365. |
| Show as failed when not sent after (minutes) | `DUTC_EMAIL_CONFIRM_MINUTES` | 5 | 1 to 120. |
| Lock an account after wrong passwords | `DUTC_PANEL_LOGIN_LOCK` | On | See Sign-in protection. |
| Wrong passwords in 15 minutes before the lock | `DUTC_PANEL_LOGIN_ATTEMPTS` | 5 | 3 to 20. |
| Lock for (minutes) | `DUTC_PANEL_LOGIN_LOCK_MINUTES` | 15 | 1 to 1440. |
| E-mail users who sign in from a new browser | `DUTC_PANEL_NEW_SIGNIN_EMAIL` | On | See Sign-in protection. |
| Who must use 2FA | `DUTC_PANEL_2FA_RULE` | Off | `off`, `admins` or `everyone`. See 2FA rules. |
| Days to turn it on | `DUTC_PANEL_2FA_GRACE_DAYS` | 14 | 1 to 90. Shows only while the rule is on. |

The last two show only while E-mail log is on. Single Sign-On being on here only shows the page. Sign-on itself
stays off until you allow it on that page.

## Permissions

Give permissions to admin roles in Admin, Roles.

| Permission | What it allows |
| --- | --- |
| `view settings` | Open the Branding and Single Sign-On pages. |
| `update settings` | Save those two pages. Without it the fields are read only. |
| Root Admin only | The Theming page, because its JavaScript runs in every visitor's browser, Root Admins' too. |
| `dutc_email_template` | The Email Templates page. `update dutc_email_template` also allows Header and footer. |
| `dutc_email` | The Emails page. The log is read only. |
| `viewList user` | The 2FA Report page. Root Admins can always open it. |

`dutc_email_template` and `dutc_email` are permission groups. Each has `viewList`, `view`, `create`, `update` and
`delete`, for example `update dutc_email_template`.

Single sign-on also needs an Application API key with Read & Write on `dutc_sso`.

## Branding

Find it at Admin, Branding. It puts your name, logos, colour and footer on every page, the sign-in page and e-mails.

1. Fill in the fields you want. Empty fields keep the panel's own look.
2. Choose Save. You see "Branding saved", or "Nothing changed".

| Field | .env name | Notes |
| --- | --- | --- |
| Panel name | `APP_NAME` | Needed. Shown in the browser tab, the sidebar when there is no logo, and e-mails. |
| Logo height | `WHITELABEL_LOGO_HEIGHT` | For example 2rem or 40px. |
| Logo | `APP_LOGO`, `WHITELABEL_LOGO_FILE` | PNG, JPG, WebP or GIF, up to 2 MB. Empty shows the panel name. |
| Logo for dark mode | `WHITELABEL_LOGO_DARK`, `WHITELABEL_LOGO_DARK_FILE` | Optional. Used in dark mode. |
| Browser tab icon | `APP_FAVICON`, `WHITELABEL_FAVICON_FILE` | ICO or PNG, square. Empty uses Pelican's icon. |
| Brand colour | `WHITELABEL_PRIMARY` | Buttons, links and highlights. Empty keeps the theme's colour. |
| Footer text | `WHITELABEL_FOOTER_TEXT` | `{year}` becomes the current year. |
| Footer link | `WHITELABEL_FOOTER_URL` | Optional. Must start with https:// or http://. |
| Show "Powered by Pelican" | `WHITELABEL_POWERED_BY` | On by default. A credit to Pelican. |

The add-on draws its own footer line when you set a footer text or link, or turn "Powered by Pelican" off. Pelican's
own credit line is then hidden.

## Theming

Find it at Admin, Theming. It adds your own CSS and JavaScript to the panel.

1. Type your CSS under Custom CSS and your script under Custom JavaScript.
2. Under Where, choose On the sign-in pages (on by default) and In the admin area (off by default).
3. Choose Save. You see "Saved".

JavaScript runs in every visitor's browser, signed in as them. Only add code you trust. In the admin area is off by
default so that a broken script can never lock admins out.

If a page breaks, add `?dutc-safe=1` to its address. The page then loads without your CSS and JavaScript, so you can
open Theming and fix the code.

## Email Templates

Find it at Admin, Email Templates. A template replaces the wording of one of the panel's emails, in one language.
The panel sends its own wording until you add a template for an email.

1. Choose New template.
2. Pick the Email and the Language. There can be one template for each email in each language.
3. Type the subject and the body. The body is Markdown and starts as `{{ greeting }}`, `{{ lines }}` and
   `{{ button }}`.
4. Leave enabled on and save.
5. Choose Preview on the row to see the email with sample values.

To add text above and below every templated email, choose Header and footer, fill in Header and Footer, and save.

| Placeholder | What it holds |
| --- | --- |
| `{{ name }}` | The user's username |
| `{{ email }}` | The user's email address |
| `{{ panel }}` | The panel's name |
| `{{ greeting }}` | The panel's own greeting line |
| `{{ lines }}` | The panel's own text for this email |
| `{{ url }}` | The link the email points to |
| `{{ action }}` | The text of the email's button |
| `{{ button }}` | The button itself. Put it on a line of its own. |

Users get the template in their own language, else the one in the panel's default language, else the panel's own
email. Links stay the ones the panel made, so a password link still works.

## Emails

Find it at Admin, Emails. It lists every email the panel tried to send: When, To, Subject, Type, Template and Status.
You can search by address or subject. The text of an email is not kept, as it can hold password links.

| Status | Meaning |
| --- | --- |
| Sent | The mail server accepted it. |
| Sending | It was handed over a moment ago and is not confirmed yet. |
| Not confirmed | The mail server never confirmed it within the minutes set in Settings. |

The Template column shows whether an email was sent with your template or with the panel's own wording. A daily job
deletes entries older than the days set in Settings.

## Single Sign-On

Find it at Admin, Single Sign-On. It lets a billing system such as WHMCS send clients straight into the panel, already
signed in. The billing system asks the panel for a one-use link, then sends the client's browser there.

1. Turn on Allow single sign-on. It is off by default.
2. Leave Also into admin accounts off unless you need it. Off is safer: a leaked API key could otherwise sign anyone
   in as an admin.
3. Set Link lifetime (seconds). The default is 60. It can be 10 to 600.
4. Choose Save.
5. In Application API, create a key and give it Read & Write on `dutc_sso`.
6. Give the key to your billing system. The page shows the address to call and an Example you can copy.

The billing system sends a POST request to `https://panel.example.com/api/application/dutc/sso`, with the key as a
Bearer token:

```
curl -X POST https://panel.example.com/api/application/dutc/sso -H 'Authorization: Bearer YOUR_KEY' \
  -H 'Accept: application/json' -d 'email=user@example.com'
```

| Field | What to send |
| --- | --- |
| `user` | The panel user id. |
| `email` | The user's email address. |
| `external_id` | The user's external id. |
| `redirect` | Optional. A path inside the panel to open, such as /server/abcd1234. |

Send at least one of `user`, `email` or `external_id`. If you send more than one, the user must match all of them.
The answer holds `url` and `expires_in`. Send the client's browser to `url`. Each sign-on is written to the activity
log.

## Sign-in protection

- **Lock:** after the set number of wrong passwords for one account from one IP address within 15 minutes, that
  account cannot sign in with its password from that address for the set time. Other addresses are not locked, so
  nobody can lock the owner out by typing wrong passwords elsewhere. Only someone who types the right password sees
  "Too many failed sign-ins. Try again in X minutes", so the lock does not tell others that the account exists.
  Wrong passwords are still in the audit log as Failed sign-in. The lock ends by itself after the set time.
- **New browser e-mail:** when someone signs in with a browser and system (for example "Chrome on Windows") not seen
  on that account in the last 90 days, the user gets an e-mail with the browser, IP address and time. The first
  sign-in on an account sends none. It is a normal panel e-mail, so it shows in the e-mail log, and you can change
  its wording under Email Templates as New Sign In.

## 2FA rules

A gentler way to make users turn on two-factor sign-in than Pelican's own "2FA required" setting, which locks people
out at once. Set it under Settings, Who must use 2FA: Off, Admins or Everyone.

1. The rule first covers a user. Their own grace period starts then, for the days set in Settings.
2. During it, every panel page shows a banner: "Turn on two-factor sign-in within N days", with a link to the
   2FA tab of their profile.
3. 7 days and 1 day before the end, they get a reminder e-mail. Each is sent once. It shows in the e-mail log, and you
   can change its wording under Email Templates as Two Factor Reminder.
4. After it, every panel page sends them to their profile until two-factor sign-in is on. They can still sign out.

Two-factor sign-in counts as on in the same way as for Pelican: an authenticator app or e-mail codes.

When Pelican's own setting already covers a group, that group is left to Pelican. For example, with Pelican set to
admins and this rule set to Everyone, only users who are not admins get the grace period.

A daily job starts grace periods, sends the reminders and forgets users the rule no longer covers. With the rule
Off it forgets every start date, so turning the rule on again later starts fresh grace periods.

Find the report at Admin, 2FA Report. It lists the users the rule covers who have not turned on two-factor sign-in,
with the days each has left. Not started means their grace period starts on their next page load or the daily run.

What it never blocks:

- The API. The rule only runs on panel pages, so API keys and the single sign-on API keep working.
- The single sign-on link. It still signs the user in. A user past the grace period then lands on their profile.
- Signing in, signing out and the profile itself, where two-factor sign-in is turned on.

| What you see | What to do |
| --- | --- |
| "The panel cannot write its .env file" on Branding | Set the `WHITELABEL_` values in the server environment. |
| A Branding field is locked with "Set by the server environment" | Change that value in the server environment. |
| "Set by the server environment, so not changed here:" | The named values were not saved. Change them there. |
| A page is broken after you added custom code | Add `?dutc-safe=1` to the address, open Theming and fix the code. |
| Your CSS or JavaScript does not load in the admin area | Turn on In the admin area on the Theming page. |
| An email still has the panel's own wording | Check the template is enabled and E-mail templates is on in Settings. |
| An email shows "Not confirmed" | The mail server never confirmed it. Check the mail settings and the panel log. |
| The API answers 404 | Turn on Allow single sign-on, and Single Sign-On in Settings. "No such user." means no match. |
| "Single sign-on into admin accounts is turned off." | The user is an admin. Turn on Also into admin accounts. |
| A client clicks the link and is not signed in | The link was used or has expired. They sign in again from billing. |

## Known limits

- Logos and icons cannot be SVG files. Each image can be up to 2 MB.
- Only the panel's own listed emails can have a template. Other mail shows as Other in the log.
- A template's button only shows when the email has a link.
- The log has no reason for an email that was not confirmed, and it does not keep the text.
- Single sign-on skips the panel's two-factor check, because the billing system has already signed the client in.
- A sign-in link works once. A `redirect` can only be a path inside the panel, never another site.
- A sign-in link address accepts 20 requests a minute.
- Sign-in protection covers the password form only. Single sign-on, OAuth, passkeys and SFTP passwords skip the lock.
- A new browser is told apart by browser and system only, so another computer with the same browser and system
  sends no e-mail.
- 2FA rules: a page that is already open keeps working until the next page load. Pelican's own setting works the
  same way.
- 2FA rules: passkeys do not count as two-factor sign-in, as in Pelican's own check.
- 2FA rules: changing the days changes the end date for everyone, as it is counted from each user's start date.
- 2FA rules: the reminders go out with the daily job, so they can arrive up to a day after the 7 or 1 day mark.
- 2FA rules: a user who turns two-factor sign-in off again after their grace period is sent to their profile at once.

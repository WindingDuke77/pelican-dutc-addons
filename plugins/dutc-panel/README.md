# DUTC Panel

Panel-wide extras for [Pelican](https://pelican.dev): branding, theming, email and sign-in. Part of
[DUTC add-ons by WindingDuke77](https://github.com/WindingDuke77/pelican-dutc-addons). GPL-3.0, credit kept (see
`LICENSE` and `NOTICE.md`).

Full guide: [DOCS.md](DOCS.md).

## What it adds
- **Branding** (Admin, Branding): panel name, logo and dark-mode logo uploads, logo height, browser tab icon, brand
  colour, footer text and link, and a "Powered by Pelican" switch. On every page, the sign-in page and emails.
- **Theming** (Admin, Theming): your own CSS and JavaScript. Off in the admin area by default, and `?dutc-safe=1` in
  the address loads any page without it if a script goes wrong.
- **Email Templates**: rewrite the emails the panel sends, per language, inside a shared header and footer, with
  placeholders such as `{{ name }}` and `{{ button }}`. Password links stay the ones the panel made.
- **Emails**: a log of every email the panel sent and whether the mail server accepted it. The text is not kept.
- **Single Sign-On**: lets a billing system such as WHMCS send clients straight into the panel. It asks the
  Application API for a one-use link (`POST /api/application/dutc/sso` with a key that has `dutc_sso`), then sends
  the client there. Off by default; admin accounts are left out unless you allow them.
- **2FA rules**: make admins or everyone turn on two-factor sign-in, with a grace period, a banner, reminder e-mails
  7 days and 1 day before the end, and a 2FA Report page. Then users can only open their profile until it is on.
  Groups that Pelican's own "2FA required" setting covers are left to Pelican.

## Permissions
Branding, Theming and Single Sign-On follow Pelican's `view settings` and `update settings`. Email Templates and
Emails use the role permissions `dutc_email_template` and `dutc_email`. The 2FA Report needs `viewList user`.

## Settings
Admin, Plugins, DUTC Panel, Settings turns Branding, Theming, Single Sign-On, e-mail templates and the e-mail log on
or off, sets how long the log is kept, and sets the 2FA rules. Saved data is kept while a part is off.

## Install
Admin, Plugins, Import, pick `dutc-panel.zip`, then Install.

## Works with
Pelican 1.0.0-rc.4 or a later 1.x, any theme. Works on its own.

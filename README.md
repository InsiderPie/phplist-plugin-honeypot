# phpList honeypot plugin

[![phpList](https://img.shields.io/badge/phpList-3.x-blue)](https://www.phplist.org)
[![License: GPL v3](https://img.shields.io/badge/License-GPLv3-blue.svg)](LICENSE)

Adds a honeypot field to the subscribe pages of phpList: an input that looks
like a genuine form field ("Organization") but is hidden from real visitors with
a css transform. Spam bots that fill in every input they find in the html of a
form therefore submit a value, and the subscription is rejected.

* No javascript, no external service, no cookies.
* Hidden with a css `transform` rather than `display: none`, so the many bots
  that skip fields hidden the usual way still fall for it.
* Invisible and unreachable for real visitors: out of the viewport, scaled to
  nothing, `aria-hidden`, and removed from the tab order.
* Rejected subscriptions are logged in the event log (and optionally mailed to
  the admin), and are **not** stored.

## Requirements

* phpList 3.3.0 or later (classic subscribe pages; the phpList 4 / Symfony
  front end is not covered).
* PHP 7.4 or later.

## Installation

The plugin lives in the `plugins` directory of the phpList admin area, i.e.
`public_html/lists/admin/plugins/HoneypotPlugin.php` and
`public_html/lists/admin/plugins/HoneypotPlugin/`.

### From the phpList admin area

Go to *Config > Manage plugins*, paste an archive URL of this repository into
the *Plugin package URL* field and click *Install plugin*:

    https://github.com/insiderpie/phplist-plugin-honeypot/archive/refs/tags/1.0.0.zip

Then enable *Honeypot* in the same page.

### Manually

    cd /path/to/public_html/lists/admin/plugins
    git clone https://github.com/insiderpie/phplist-plugin-honeypot.git tmp
    cp -r tmp/plugins/. .
    rm -rf tmp

Or download a release archive and copy the contents of its `plugins` directory
into `public_html/lists/admin/plugins`. Keep the files readable by the web
server user (`chmod 644`, directories `755`), otherwise phpList reports
"initialisation of plugin HoneypotPlugin failed".

Finally enable the plugin on *Config > Manage plugins*. To enable it from
`lists/config/config.php` instead, for an automated deployment:

```php
$plugins_autoenable = array('HoneypotPlugin');
```

## How it works

The field is added just above the lists of the subscribe page:

```html
<div aria-hidden="true" style="position:absolute;left:-9999px;top:auto;
     width:1px;height:1px;overflow:hidden;transform:scale(0.01) translateY(-9999px);transform-origin:0 0;">
  <label for="organization">Organization</label>
  <input type="text" id="organization" name="organization" value="" size="20" tabindex="-1"
         autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"
         data-lpignore="true" data-1p-ignore="true" />
</div>
```

phpList hooks used:

| Hook | Purpose |
| --- | --- |
| `displaySubscriptionChoice()` | adds the field to `p=subscribe` and `p=asubscribe` |
| `validateSubscriptionPage()` | rejects the subscription when the field carries any value |
| `displaySubscribepageEdit()` | checkbox on the subscribe page editor |
| `processSubscribePageEdit()` | stores that checkbox in `subscribepage_data` |

Details:

* Only signup requests are checked, so the preferences page, where existing
  subscribers update their details, is left alone.
* The field is validated even on subscribe pages that opted out of displaying
  it, because no genuine visitor of such a page can submit a value for it.
* An empty value is accepted, as are requests without the field at all. Array
  values (`organization[]=...`) are treated as filled in.
* The field name is validated before use. Names that are not valid form field
  identifiers, or that would clash with a field phpList needs itself (`email`,
  `attribute1`, `subscribe`, ...), fall back to `organization`, so a
  misconfiguration cannot block every genuine subscription.

## Settings

*Config > Settings > honeypot settings*

| Setting | Default | Description |
| --- | --- | --- |
| Add the honeypot field to subscribe pages | Yes | Master switch for the whole plugin |
| Name of the honeypot field | `organization` | Name attribute of the input |
| Label that is displayed for the honeypot field | `Organization` | The text that bots, and nobody else, see |
| Message to display when the honeypot field has been filled in | "Sorry, your subscription could not be processed..." | Error shown on the subscribe page |
| Log an event for each rejected subscription | Yes | Writes an entry to the event log |
| Send an email to the admin for each rejected subscription | No | Sends a copy of that entry to the admin address |

Each subscribe page has an *Include the honeypot field in this subscribe page*
checkbox on *Config > Subscribe pages*. Pages that were created before the
plugin was installed include the field by default.

## Notes and caveats

* Browser autofill can, in rare cases, fill in a field for a genuine visitor.
  That is why the input carries `autocomplete="off"` and password manager hints;
  if real subscribers report rejections, change the field name to something
  browser autofill does not recognise, e.g. `hp_company`.
* A honeypot stops the simplest bots only. It complements, but does not replace,
  a captcha or a spam address check.
* phpList ships its own hidden `VerificationCodeX` field (`USE_SPAM_BLOCK`),
  which silently discards the submission. This plugin is independent of it.

## Uninstalling

Disable the plugin on *Config > Manage plugins*, then delete
`admin/plugins/HoneypotPlugin.php` and the `admin/plugins/HoneypotPlugin`
directory. The `honeypot_*` settings and the `honeypot_include` subscribe page
setting can be left in place; they are ignored once the plugin is gone.

## License

GNU General Public License, version 3. See [LICENSE](LICENSE).

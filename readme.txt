# Antispam Bee #
* Contributors:      pluginkollektiv, websupporter, schlessera, zodiac1978, swissspidy, krafit, kau-boy, florianbrinkmann, pfefferle
* Tags:              anti-spam, antispam, comments, spam filter, spam protection
* Donate link:       https://www.paypal.com/cgi-bin/webscr?cmd=_donations&business=TD4AMD2D8EMZW
* Requires at least: 4.7
* Tested up to:      7.2
* Requires PHP:      7.4
* Stable tag:        3.0.0-rc.3
* License:           GPLv2 or later
* License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Sophisticated antispam plugin for effective daily comment and linkback spam-fighting. Built with data protection and privacy in mind.

## Description ##
Say Goodbye to comment spam on your WordPress blog or website. *Antispam Bee* blocks spam comments and linkbacks effectively, without captchas and without sending personal information to third-party services. It is free of charge, ad-free and 100% GDPR-compliant.

### Feature/Settings Overview ###
* Trust approved commenters.
* Trust commenters with a Gravatar.
* Consider the comment time.
* Allow comments only in a certain language.
* Block or allow commenters from certain countries.
* Treat BBCode links as spam.
* Use regular expressions.
* Search the local spam database for commenters previously marked as spammers.
* Notify admins by e-mail about incoming spam.
* Delete existing spam after n days.
* Limit approval to comments/pings (will delete other comment types).
* Select spam indicators to send comments to deletion directly.
* Optionally exclude trackbacks and pingbacks from spam detection.
* Optionally spam-check comment forms on archive pages.
* Display spam statistics on the dashboard, including daily updates of spam detection rate and a total of blocked spam comments.

### Support ###
* Community support via the [support forums on wordpress.org](https://wordpress.org/support/plugin/antispam-bee)
* Read [the documentation](https://antispambee.pluginkollektiv.org/documentation/)
* We don’t handle support via e-mail, Twitter, GitHub issues, etc.

### Contribute ###
* Active development of this plugin is handled [on GitHub](https://github.com/pluginkollektiv/antispam-bee).
* Pull requests for documented bugs are highly appreciated.
* If you think you’ve found a bug (e.g., you’re experiencing unexpected behavior), please post at the [support forums](https://wordpress.org/support/plugin/antispam-bee) first.
* If you want to help us translate this plugin, you can do so [on WordPress Translate](https://translate.wordpress.org/projects/wp-plugins/antispam-bee).

### Credits ###
* Author: [Sergej Müller](https://sergejmueller.github.io/)
* Maintainers: [pluginkollektiv](https://pluginkollektiv.org)

## Installation ##
* If you don’t know how to install a plugin for WordPress, [here’s how](https://wordpress.org/documentation/article/manage-plugins/#automatic-plugin-installation-1).

### Requirements ###
* PHP 7.4 or greater
* WordPress 4.6 or greater

### Settings ###
After you have activated *Antispam Bee*, the plugin will block spam comments out of the box. However, you may want to visit *Settings → Antispam Bee* to configure your custom set of antispam options that works best for your site.

## Frequently Asked Questions ##

### Does Antispam Bee prevent spam registrations or protect form plugins? ###
Antispam Bee works best with default WordPress comments. It does not help to protect form plugins and does not prevent spam registrations. Hopefully, we can provide better hooks for third-party plugins to use Antispam Bee to fill this gap in the forthcoming new major version.

### Does Antispam Bee work with Jetpack, wpDiscuz, Disqus Comments and similar comment plugins? ###
Antispam Bee works best with default WordPress comments. It is not compatible with Jetpack, wpDiscuz or Disqus Comments as those plugins load a new comment form within an iframe. Thus, Antispam Bee cannot access the comment form directly.

### Does Antispam Bee work with AJAX comment plugins or similar theme features? ###
Whether Antispam Bee works with a comment form submitted via AJAX depends on how the AJAX request is made. If the request goes to the file that usually also receives the comments, Antispam Bee could work with it out of the box (the [WP Ajaxify Comments](https://wordpress.org/plugins/wp-ajaxify-comments/) plugin does this, for example).

If the comments are sent to the `admin-ajax.php`, the `antispam_bee_disallow_ajax_calls` filter must be used to run ASB for requests to that file as well. If the script does not send all form data to the file, but only some selected ones, further customization is probably necessary, as [exemplified in this post by Torsten Landsiedel](https://torstenlandsiedel.de/2020/10/04/ajaxifizierte-kommentare-und-antispam-bee/) (in German).

### The honeypot field is visible on my site, which uses a strict Content Security Policy. What can I do? ###
Antispam Bee hides its honeypot field with inline styles. If your site sends a Content Security Policy that does not allow inline styles (a `style-src` directive without `'unsafe-inline'`), the browser drops those styles and the field becomes visible to your visitors.

Use the `antispam_bee_honeypot_styles` filter to return an empty string, so no inline styles are rendered at all:

`
add_filter( 'antispam_bee_honeypot_styles', '__return_empty_string' );
`

Then hide the field from your own stylesheet, which your policy already allows:

`
[aria-label="hp-comment"] {
    padding: 0 !important;
    clip: rect(1px, 1px, 1px, 1px) !important;
    position: absolute !important;
    white-space: nowrap !important;
    height: 1px !important;
    width: 1px !important;
    overflow: hidden !important;
}
`

The honeypot deliberately copies the id and the name of the real comment field, so `aria-label="hp-comment"` is the attribute to select it by. The same filter can also be used to return a modified set of styles instead of an empty one. Do not hide the field with `display: none` or `visibility: hidden`, as many spam bots skip fields hidden that way, which is exactly what the honeypot needs them not to do.

### How can I customize the regular expressions used for spam detection? ###
The "Regular Expression" rule ships with a set of built-in patterns that can be adjusted via the `antispam_bee_patterns` filter. Every pattern is an array of subject fields (`ip`, `host`, `rawurl`, `body`, `email`, `author`, `useragent`) mapped to a regular expression without delimiters. All fields of a pattern must match for a reaction to be flagged as spam.

Each built-in pattern has a stable identifier as its array key (prefixed with `asb-`), so single patterns can be removed or modified without touching the others:

`
add_filter( 'antispam_bee_patterns', function ( $patterns ) {
    // Remove a built-in pattern.
    unset( $patterns['asb-spam-keywords-author'] );

    // Extend a built-in pattern.
    $patterns['asb-known-spam-hosts']['host'] .= '|^(www\.)?example\.com$';

    // Add your own pattern.
    $patterns['my-plugin-crypto-body'] = [
        'body' => 'crypto giveaway|free bitcoin',
    ];

    return $patterns;
} );
`

### Does Antispam Bee store any private user data, and is it compliant with GDPR? ###
Antispam Bee is developed in Europe. You might have heard we can be a bit nitpicky over here when it comes to privacy. The plugin does not save private user data and is 100% compliant with GDPR.

### Will I have to edit any theme templates to get Antispam Bee to work? ###
No, the plugin works as is. You may want to configure your favorite settings, though.

### Does Antispam Bee work with shortened IPs? ###
Generally yes. However, running Antispam Bee with truncated or shortened IP addresses in comment metadata is not recommended. Because the name and the e-mail address of a comment are not unique, the IP address is the only reliable measure. The more complete the stored IP addresses, the more reliable the assignment or detection of spam.

### How can I submit undetected spam? ###
If the antispam plugin has let some spam comments through, these comments can be reported for analysis. A [Google Form](http://goo.gl/forms/ITzVHXkLVL) was created for this purpose.

### Can I use my own IPLocate API key for the country rule? ###
Yes. The country rule looks the visitor's country up at IPLocate, which rate-limits requests that carry no API key. Define the constant `ANTISPAM_BEE_IPLOCATE_API_KEY` in your `wp-config.php` and set it to your key:

> define( 'ANTISPAM_BEE_IPLOCATE_API_KEY', getenv( 'IPLOCATE_API_KEY' ) );

Reading it from the environment like this keeps the key out of your code and out of version control. The value is passed to the `antispam_bee_iplocate_api_key` filter, so a filter can still override it.

That filter was called `antispam_bee_country_spam_apikey` before 3.0.0. The old name still works, but it is deprecated and will be removed in 4.0.

### Antispam Bee with Varnish? ###
If WordPress is operated with Apache + Varnish, the actual IP address of the visitors does not appear in WordPress. Accordingly, Antispam Bee lacks the basis it needs to function correctly. An adaptation in the Varnish configuration file /etc/varnish/default.vcl provides a remedy and forwards the original (not from Apache) IP address in the HTTP header X-Forwarded-For:

> if (req.restarts == 0) {
>     set req.http.X-Forwarded-For = client.ip;
> }

### Are there some paid services or limitations? ###
No, Antispam Bee is free forever, for both private and commercial projects. You can use it on as many sites as you want. There is no limitation to the number of sites you use the plugin on.

Complete documentation is available on [pluginkollektiv.org](https://antispambee.pluginkollektiv.org/documentation/).

### Can I log detected spam for Fail2Ban? ###
Yes. Define the constant `ANTISPAM_BEE_SPAM_LOG` in your `wp-config.php`. Set it to the absolute path of a writable file to choose the name yourself, which is what a Fail2Ban jail needs, or to `true` to let Antispam Bee pick one. Antispam Bee then appends one line per detected spam item:

> 2026-01-15T10:23:45+01:00 ip=192.0.2.42 type=comment post=474 reasons=asb-honeypot

The fields are space-separated `key=value` pairs, and every value is free of spaces, so the line can be parsed without quoting. A field that does not apply to a reaction is written as `-`; a form submission, for example, has no post to refer to. `reasons` lists the slugs of the rules that caught the item, so a Fail2Ban jail can ban honeypot hits longer than other detections.

A ready-made filter and an example jail ship with the plugin, in the `fail2ban` directory:

> cp wp-content/plugins/antispam-bee/fail2ban/filter.d/antispam-bee.conf /etc/fail2ban/filter.d/
> cp wp-content/plugins/antispam-bee/fail2ban/jail.d/antispam-bee.local /etc/fail2ban/jail.d/

Then set `logpath` in the jail to the file `ANTISPAM_BEE_SPAM_LOG` writes to and reload Fail2Ban. Check the result with `fail2ban-regex /path/to/your.log /etc/fail2ban/filter.d/antispam-bee.conf`, which reports how many lines matched.

The shipped filter matches the IP by field name rather than by position, because that field is the one Fail2Ban needs and it keeps its name and shape in future versions of the format:

`failregex = ^.*?\bip=<HOST>\b`

The `?` matters. Without it the expression is greedy and binds to the *last* `ip=` on the line, so a field added by a plugin whose value happens to contain `ip=` would decide who gets banned. Every release checks this expression against a freshly written log line, so a change to the format that would stop your jail matching cannot pass unnoticed — which is the reason to prefer the shipped filter over a hand-written one.

Because the reasons are logged, a jail can also act on one detection only — banning honeypot hits, which no human ever triggers, for far longer than a content-based match:

`failregex = ^\s*ip=<HOST> .*\breasons=(?:\S+,)?asb-honeypot(?:,\S+)?(?:\s|$)`

Two things to know when writing your own. Fail2Ban removes the timestamp from the line before applying `failregex`, so do not try to match it — anchor on `ip=` instead. And a stricter expression that spells out the whole line, such as `^\s*ip=<HOST> type=\S+ post=\S+ reasons=\S+`, is more precise but will stop matching if the field set ever changes; the short form above is the one to prefer unless you need the precision.

To add a field of your own, use the `antispam_bee_spam_log_fields` filter: it receives the fields as an associative array, and anything you append becomes another `key=value` pair at the end of the line. Keys and values are cleaned up afterwards, so an added field cannot break the format.

To replace the line wholesale — with CSV, JSON or anything else — use the `antispam_bee_spam_log_entry` filter, or return an empty string from it to skip an item.

With `true`, the file is written to the directory in `ANTISPAM_BEE_SPAM_LOG_DIR`, or to `wp-content` when that is unset, under a name ending in a site-specific suffix — the log holds IP addresses, and `wp-content` is usually reachable from the web, so the name must not be guessable. The suffix does not change, so a Fail2Ban `logpath` keeps matching it.

The older `ANTISPAM_BEE_LOG_FILE` still works, is read as a file path, and keeps writing the line it always has, unchanged by any of the above:

> 2026-01-15 10:23:45 comment for post=474 from host=192.0.2.42 marked as spam

It is not affected by the `antispam_bee_spam_log_fields`/`antispam_bee_spam_log_entry` filters, which only apply to `ANTISPAM_BEE_SPAM_LOG`. It will be removed in 4.0 — migrate to `ANTISPAM_BEE_SPAM_LOG` and update your Fail2Ban filter to the new format when you do.

### How can I report security bugs? ###
You can report security bugs through the Patchstack Vulnerability Disclosure Program. The Patchstack team helps validate, triage and handle any security vulnerabilities. [Report a security vulnerability.](https://patchstack.com/database/vdp/445425e4-f5dd-4404-80a7-690999f5bcb3)

## Changelog ##

### 3.0.0 ###
    * Complete code rewrite and backend UI overhaul
    * Allows extending Antispam Bee with your own rules
    * Allows using Antispam Bee rules for other reactions than comments, for example, forms
    * The built-in patterns of the regular expression rule now have stable identifiers as array keys, so single patterns can be removed or modified via the `antispam_bee_patterns` filter
    * A new `ANTISPAM_BEE_SPAM_LOG` constant replaces `ANTISPAM_BEE_LOG_FILE` and writes a `key=value` format with an ISO 8601 timestamp, records the reasons an item was detected and supports reactions other than comments. `ANTISPAM_BEE_LOG_FILE` still works and keeps writing the old format until 4.0. Fail2Ban filters written for the old format need to be updated to match `ip=<HOST>` once you switch
    * The spam log and the debug log are configured the same way: `ANTISPAM_BEE_SPAM_LOG` and `ANTISPAM_BEE_DEBUG_LOG` take a file path, or `true` for a generated file name, and `ANTISPAM_BEE_SPAM_LOG_DIR` and `ANTISPAM_BEE_DEBUG_LOG_DIR` set the directory for a generated name. `ANTISPAM_BEE_LOG_FILE` and `ANTISPAM_BEE_DEBUG_MODE_ENABLED` are deprecated and show a notice in the admin
    * The honeypot now also works with themes that render the comment field as a text input instead of a textarea
    * Enhancement: The country, language and Gravatar rules cache the answers of the external services for a short time, so a burst of comments no longer sends one request per comment and rule
    * Fix: The language rule now also checks comments written in a script that does not delimit its words with spaces, for example Chinese, Japanese, Korean or Thai
    * Fix: The language rule no longer marks a comment as spam if the language could not be determined at all
    * Fix: IP addresses are now anonymized by masking the host portion of the address: a /24 for IPv4, the same network WordPress itself keeps, as in Antispam Bee 2.x, and a /48 for IPv6 instead of only its first two groups
    * Fix: The country rule no longer asks the geolocation service about loopback, link-local and private addresses, which have no country anyway — a local installation and a site behind a reverse proxy without a `pre_comment_user_ip` filter stop sending requests altogether
    * Fix: The regular expression rule no longer raises a PHP warning when the author or the content of a comment is not valid UTF-8
    * Fix: The country rule works again without an IPLocate API key — an empty `apikey` parameter made the geolocation service reject every lookup. A key set through the `antispam_bee_country_spam_apikey` filter is now sent as a request header, which also keeps it out of proxy and server logs
    * Fix: The honeypot field names are stored once instead of being derived from the salts in `wp-config.php` on every request, so a comment form served from a page cache keeps working after those salts are rotated or the site is migrated. A site that configured its salts keeps the field names it already used in Antispam Bee 2.x
    * Enhancement: New `antispam_bee_country_spam_ip` filter to change which address the country rule looks up — mask it differently, send the original one for a more precise country, or return an empty string to skip the lookup
    * Fix: The "Trust approved commenters" rule now matches the author name and the email address together, the way WordPress core does for its own "Comment author must have a previously approved comment" setting, instead of trusting every submission that carries a known email address. A commenter who has a user account is matched by that account
    * Fix: Comments created through the REST API are now checked as well. The REST controller inserts a comment without firing `preprocess_comment`, so such a comment previously reached the database without any rule being applied. The spam reasons and the notification email are now hooked to `wp_insert_comment`, which every channel runs through
    * Fix: The rules now compare a comment against the database in the same unslashed form WordPress stores it in. An author name or email address containing a quote or a backslash — `O'Brien`, for example — is matched correctly by the "Trust approved commenters" and local spam database rules instead of being missed
    * Fix: The spam log no longer rejects a Windows absolute path (`C:\...`) for `ANTISPAM_BEE_LOG_FILE`, which silently disabled logging — and with it the documented Fail2Ban setup — on every Windows/IIS install
    * Fix: The regular expression rule no longer flags every reaction as spam when a pattern added or modified through the `antispam_bee_patterns` filter is emptied out field by field rather than removed entirely
    * Fix: A spam verdict now only applies to the comment that was checked. Any other comment created later in the same request is no longer marked as spam, and the spam reasons and the notification email are no longer attached to a comment inserted before it
    * Fix: The regular expression rule now also matches a host or URL written with the lookalike characters a browser maps to ASCII before resolving it — the ideographic full stop in `bit。ly`, for example, or fullwidth letters — which previously slipped past every pattern
    * Fix: The regular expression rule no longer flags ordinary words that only contain a spam keyword, such as "updating" or "Sussex" from a `mail.ru` or `yandex` address, or a short author name such as "Ed" at the end of "linked" when a URL follows
    * Fix: A comment or an author name that is just "0" is no longer flagged as empty data
    * Fix: Deleting old spam now measures the age of a comment in UTC. The database server's local time was compared with the comment's UTC date, so on a server not running in UTC, spam was deleted a few hours too early or too late
    * Fix: Deleting old spam now works in batches, so a large backlog is cleaned up step by step instead of in a single statement that may never finish. The comments table is only optimized if spam was deleted

### 2.12.0 ###
  * Security: Fixed a stored XSS where a Contributor-level post could hide `name=comment` inside another attribute's quoted value and have the honeypot rewrite splice it into a real, executing attribute when "Check complete site markup for comment forms" was on, which it effectively was by default
  * Security: An unset "Check complete site markup for comment forms" option is no longer treated as enabled
  * Security: Fixed two further bypasses of the honeypot rewrite fix above: a `name="comment` value without its closing quote, and an `id` attribute whose opening and closing quotes did not match, could each still let attacker-chosen text following them be echoed back as real, executing attributes
  * Security: On WordPress 6.2 and higher, "Check complete site markup for comment forms" now locates and rewrites the comment textarea with `WP_HTML_Tag_Processor` instead of a regex scan of the raw page, so attacker-chosen text that merely looks like a `<textarea name="comment" ...>` tag can no longer be mistaken for the genuine field; sites on older WordPress versions keep the regex-based fallback
  * Enhancement: Admin notice recruiting testers for the Antispam Bee 3.0.0 pre-release

### 2.11.13 ###
  * Enhancement: New filter `antispam_bee_honeypot_styles` to change the styles of the honeypot field
  * Fix: Escape the URL of the settings link (Thanks @thisismyurl!)
  * Fix: Strip tags in the spam notification email the WordPress way (Thanks @thisismyurl!)
  * Fix: Show the plugin update notice again (Thanks @thisismyurl!)
  * Fix: Reject more invalid paths for the spam log file (Thanks @thisismyurl!)
  * Fix: Return a boolean from the mobile theme check (Thanks @thisismyurl!)
  * Tweak: Use the WordPress function for the word count type
  * Maintenance: Tested up to WordPress 7.1

### 2.11.12 ###
  * Fix: Fatal error in the dashboard spam counter (Thanks @robertstaddon!)

### 2.11.11 ###
  * Enhancement: Add a shorturl.fm spam pattern

### 2.11.10 ###
  * Fix: remove build-tool warnings from minified JavaScript and CSS resources

### 2.11.9 ###
  * Tweak: Improved compatibility with unquoted HTML attributes in comment forms
  * Maintenance: Tested up to WordPress 7.0

### 2.11.8 ###
  * Tweak: Minor code changes and housekeeping
  * Tweak: Add a link to Patchstack in readme
  * Maintenance: Tested up to WordPress 6.8

### 2.11.7 ###
  * Tweak: Use SCRIPT_NAME instead of REQUEST_URI to check the path
  * Fix: Remove `add_reasons_to_defaults()` from general initialization for better WordPress 6.7 compatibility
  * Maintenance: Tested up to WordPress 6.7

### 2.11.6 ###
  * Fix: Delete a missed out option on uninstallation (Thanks @okvee!)
  * Tweak: Minor i18n improvements (Thanks Pedro!)
  * Tweak: Minor code changes and housekeeping
  * Tweak: Updated dependencies

### 2.11.5 ###
IMPORTANT: If you use the country check and are behind a proxy or similar, you need to use the `antispam_bee_trusted_ip` filter to get the correct IP from a header like `HTTP_X_FORWARDED` (don’t return an empty value here, otherwise all comments are marked as spam).

  * Fix: Usage of core filter `pre_comment_user_ip` breaks ASB if the IP address is removed for GDPR compliance

### 2.11.4 ###
IMPORTANT: If you use the country check and are behind a proxy or similar, you need to use the `pre_comment_user_ip` filter to get the correct IP from a header like `HTTP_X_FORWARDED`.

  * Fix: Read client IP for country check from `REMOTE_ADDR` only (filterable via `pre_comment_user_ip`)
  * Fix: No spam reason in spam notification email and related PHP warning
  * Fix: Remove outdated info from readme
  * Enhancement: Show the upgrade notice on the plugin overview page
  * Maintenance: Tested up to WordPress 6.3

### 2.11.3 ###
  * Fix: Multiselect for "Delete comments by spam reasons" was not saving values
  * Fix: Fix a broken link for ISO country codes
  * Maintenance: Added test for PHP 8.2
  * Maintenance: Tested up to WordPress 6.2

### 2.11.2 ###
  * Tweak: remove superfluous translations
  * Tweak: make an FAQ link an anchor link
  * Fix: spam counter no longer raises a warning with PHP 8.1 if no spam is present yet
  * Fix: spam reasons are now localized correctly
  * Fix: Translations were loaded twice on some admin pages
  * Maintenance: Tested up to WordPress 6.1

### 2.11.1 ###
  * Tweak: remove superfluous type attribute from the inline script tag
  * Maintenance: Tested up to WordPress 6.0

### 2.11.0 ###
  * Fix: Allow empty comments if `allow_empty_comment` is set to true
  * Fix: Add `aria-label` to work around bug in a11y testing tools
  * Fix: Change priority for `comment_form_field_comment` from 10 to 99
  * Tweak: Updated some FAQ entries
  * Tweak: Updated build tooling

### 2.10.0 ###
  * Fix: Switch from ip2country.info to iplocate.io for country check
  * Enhancement: Use filter to add the honeypot field instead of output buffering for new installations and added an option to switch between the both ways
  * Tweak: Added comment user agent to regex pattern check
  * Tweak: Make the ping detection filterable to support new comment types
  * Tweak: Updated internal documentation links
  * Tweak: Several updates and optimizations in the testing process
  * Tweak: Adjust color palette to a recent WP version
  * Tweak: Adjust wording in variables and option names
  * Readme: Add new contributor and clean up unused code


### 2.9.4 ###
  * Enhancement: Add filter to allow ajax calls
  * Tweak: Better wording for BBCode feature in plugin description
  * Tweak: Better screenshots in the plugin directory
  * Maintenance: Tested up to WordPress 5.7

### 2.9.3 ###
  * Fixed: Compatibility with WordPress 5.5
  * Fixed: Undefined index on the spam list page
  * Tweak: Better wording on the settings page
  * Tweak: AMP compatibility
  * Tweak: Protect CSS from overwriting through bad themes

### 2.9.2 ###
  * Fix: Delete comment meta for deleted old spam. For the cleanup of older orphaned comment meta we suggest the usage of [WP Sweep](https://wordpress.org/plugins/wp-sweep/)
  * Fix: Statistics in the dashboard showed the wrong value
  * Tweak: Change autocomplete attribute to "new-password"
  * Tweak: Autoptimize compatibility improved
  * Tweak: Renamed blacklist/whitelist to a better phrase
  * Tweak: Added a new pattern
  * Tweak: UI and text optimizations
  * Tweak: Better compatibility with some server configurations
  * Tweak: Make spam reason sortable and filterable
  * Tweak: Add spam reason for manually marked spam
  * Maintenance: Deleted unused code
  * Maintenance: Removed Fake IP check (unreliable and producing false positives)
  * Maintenance: Fix some coding standard issues
  * Maintenance: Tested up to WordPress 5.4
  * Maintenance: Tested up to PHP 7.4

### 2.9.1 ###
  * Improved backend accessibility
  * Prefilled comment textareas do now work with the honeypot
  * Compatible with the AMP plugin (https://wordpress.org/plugins/amp/)
  * Improved dashboard tooltips
  * Improvements for the language detection API
  * Scalable IP look up for a local spam database

### 2.9.0 ###
  * Introduction of coding standards.
  * Switch to franc language detection API for the language check.
  * Do no longer overwrite the IP address WordPress saves with the comment by using `pre_comment_user_ip`.
  * Do not show "Trust commenters with a Gravatar" if the "Show Gravatar" option is not set.
  * Skip the checks when I ping myself.
  * Fixes some wrong usages of the translation functions.
  * Use the regular expressions check also for trackbacks.
  * Add an option to delete Antispam Bee related data when the plugin gets deleted via the admin interface.
  * Save a hashed + salted IP for every comment
  * New check for incoming trackbacks.
  * Introduction of behat tests.
  * Updates the used JavaScript library for the statistics widget.
  * Bugfix in the "Comment form used outside posts" option.

### 2.8.1 ###
  * PHP 5.3 compatibility
  * Bugfix where a spam trackback produced a fatal error
  * For more details see https://github.com/pluginkollektiv/antispam-bee/milestone/8?closed=1

### 2.8.0 ###
   * Removed stopforumspam.com to avoid potential GDPR violation
   * Improves IP handling to comply with GDPR
   * Improves PHP7.2 compatibility
   * Fixes small bug on mobile views
   * Allow more than one language in language check
   * Minor interface improvements
   * Remove old Russian and Dutch translation files
   * For more details see https://github.com/pluginkollektiv/antispam-bee/milestone/4?closed=1

### 2.7.1 ###
   * Fixes an incompatibility with Chrome autofill
   * Fixes some incompatibilities with other plugins/themes where the comment field was left empty
   * Support for RTL
   * Solve some translation/language issues
   * A new filter to add languages to the language check
   * For more details see https://github.com/pluginkollektiv/antispam-bee/milestone/6?closed=1

### 2.7.0 ###
   * Country check is back again (thanks to Sergej Müller for his amazing work and the service page)
   * Improved Honeypot
   * Language check through Google Translate API is back again (thanks to Simon Kraft of https://moenus.net/ for offering to cover the costs)
   * More default Regexes
   * Unit Test Framework
   * Accessibility and GUI improvements
   * An [english documentation](https://github.com/pluginkollektiv/antispam-bee/wiki) is now available, too. Some corrections in the German documentation.
   * Some bugfixes - Among other things for WPML compatibility
   * For more details see https://github.com/pluginkollektiv/antispam-bee/milestone/3?closed=1

### 2.6.9 ###
   * Updates donation links throughout the plugin
   * Fixes an error where JavaScript on the dashboard was erroneously being enqueued
   * Ensures compatibility with the latest WordPress version

### 2.6.8 ###
   * added a POT file
   * updated German translation, added formal version
   * updated plugin text domain to include a dash instead of an underscore
   * updated, translated + formatted README.md
   * updated expired link URLs in plugin and languages files
   * updated [plugin authors](https://pluginkollektiv.org/hello-world/)

### 2.6.7 ###
   * Removal of functions *Block comments from specific countries* and *Allow comments only in certain language* for financial reasons - [more information](https://antispambee.pluginkollektiv.org/news/2015/removal-of-allow-comments-only-in-certain-language/)

### 2.6.6 ###
   * Switch to the official Google Translation API
   * *Release time investment (Development & QA): 2.5 h*

### 2.6.5 ###
   * Fix: Return parameters on `dashboard_glance_items` callback / thx [@toscho](https://twitter.com/toscho)
   * New function: Trust commenters with a Gravatar / thx [@glueckpress](https://twitter.com/glueckpress)
   * Additional plausibility checks and filters
   * *Release time investment (Development & QA): 12 h*

### 2.6.4 ###
   * Consideration of the comment time (Spam if a comment was written in less than 5 seconds) - [more information](https://antispambee.pluginkollektiv.org/news/2014/antispam-bee-2-6-4/)
   * *Release time investment (Development & QA): 6.25 h*

### 2.6.3 ###
   * Sorting for the Antispam Bee column in the spam comments overview
   * Code refactoring around the use of REQUEST_URI
   * *Release time investment (Development & QA): 2.75 h*

### 2.6.2 ###
   * Improving detection of fake IPs
   * *Release time investment (Development & QA): 11 h*

### 2.6.1 ###
   * Code refactoring of options management
   * Support for `HTTP_FORWARDED_FOR` header
   * *Release time investment (Development & QA): 8.5 h*

### 2.6.0 ###
   * Optimizations for WordPress 3.8
   * Clear invalid UTF-8 characters in comment fields
   * Spam reason as a column in the table with spam comments

For the complete changelog, check out our [GitHub repository](https://github.com/pluginkollektiv/antispam-bee).

== Upgrade Notice ==

= 2.11.5 =
Instead of pre_comment_user_ip you need to use our new filter antispam_bee_trusted_ip to send the correct IP address

= 2.11.3 =
The multiselect field for "Delete comments by spam reasons" did not store any values in the last version - please check the setting after the update!

= 2.8.0 =
This update makes sure your spam check is GDPR-compliant, no matter the options you choose. Please make sure to update before May 25th!

## Screenshots ##
1. Block or allow comments from specific countries.
2. Allow comments only in certain languages.
3. Add useful spam stats to your dashboard.
4. Tailor WordPress' spam management to your workflow.

=== Amplify Site Check ===
Contributors: amplifyis
Tags: broken links, seo, alt text, site audit, accessibility
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find broken links and images, missing titles, meta descriptions and alt text, invalid structured data and 404 pages, with how to fix each one.

== Description ==

Amplify Site Check reads the published pages of your own site and lists what needs fixing, sorted by severity, with plain instructions for WordPress.

Go to **Tools → Site Check** and press **Scan this site**. The scan reads the home page, your published pages and recent posts (up to 8 pages), checks up to 12 links and images on your site to see if they still work, and shows each issue with:

* how serious it is (error, warning or note),
* which page it is on,
* what was found, and
* how to fix it in WordPress.

You can filter the list by severity, by type of check and by page.

= What it checks =

**Links and images**

* Pages that return an error such as 404 or 500
* Broken links and broken images
* Images with no alt text, or generic alt text such as "image" or a file name
* Image tags with no source
* Links with no destination, links with no name, and links that only point at #
* Insecure (http) files on https pages

**Titles and descriptions**

* Missing, duplicate, repeated or very short/long page titles
* Missing, duplicate, repeated or very short/long meta descriptions

**Headings**

* Missing H1, more than one H1, and skipped heading levels

**Structured data**

* JSON-LD that is not valid JSON, JSON-LD without @type, and pages with no structured data

**Page setup**

* Missing language attribute, viewport, canonical link (or more than one), social preview (Open Graph) tags and site icon

**Speed hints**

* Script files that block the first paint, images without width and height, very large HTML, and slow responses. These are hints from one request, not Lighthouse or Core Web Vitals scores.

= What it does not do =

* It does not change your site. It only reads public pages, like a visitor would.
* It does not run in the background or on a schedule. A scan only runs when an administrator presses the button.
* It does not send data to Amplify. There is no account, no API key and no tracking.
* By default it only requests pages and files on your own site. Addresses on other sites are requested only if you tick **Also check links to other sites** before you scan.
* Everything is free. No features are locked.

If you would rather have someone fix the issues for you, the results page has a link to [Amplify](https://amplify.is), the team that makes this plugin. Using the plugin does not require it.

== Installation ==

1. Install the plugin from **Plugins → Add New**, or upload the `amplify-site-check` folder to `/wp-content/plugins/`.
2. Activate it.
3. Go to **Tools → Site Check** and press **Scan this site**.

Only users who can manage options (administrators) can see the screen and run a scan.

== Frequently Asked Questions ==

= Why does the scan only read 8 pages? =

To keep each scan short and light on your server. Site Check reads the home page first, then pages linked from it, then your published pages and recent posts. A note at the bottom of the report says when pages were left for a later scan.

= Does it check links to other sites? =

Not by default. Tick **Also check links to other sites** before a scan to include them. Site Check then sends one request (HEAD, or GET if HEAD is refused) to each linked address or image on another site, up to the limit. That option is also required before the scanner will follow a redirect from your site to another host. See **External services** for what is sent.

= The scan says it could not open the home page. =

Site Check reads your pages by requesting them from your own server. Some hosts block a site from making requests to itself, and security plugins, firewalls or maintenance mode can do the same. Ask your host to allow "loopback requests"; **Tools → Site Health** also reports whether they work.

= Why is a page reported as 401, 403 or 429? =

The page refused the scanner, often because of a security plugin or firewall. Site Check reports this as a warning and does not call the page missing.

= Where are the results stored? =

The last report is saved as a transient (temporary data in the WordPress database) for one hour, so you can come back to it. Press **Clear this report** to remove it at once. Deleting the plugin also removes it. The plugin adds no tables and no options.

= Does it work on multisite? =

Yes, per site. Each site's administrators can scan that site.

== Privacy ==

Amplify Site Check does not collect, store or send personal data. It does not set cookies, does not track usage, and does not send data to Amplify.

A scan runs only when an administrator presses the button. The plugin then requests public pages of your own site from your own server. Those requests include a user agent of "AmplifySiteCheck" and come from your server. No personal data, account information or form input is sent.

If you tick "Also check links to other sites", the plugin also requests external addresses as described under External services.

The report (page addresses, titles and the issues found) is kept in a WordPress transient for one hour and can be cleared at any time.

== External services ==

By default this plugin only contacts your own WordPress site. It does not call Amplify's servers or any third-party API.

= Your own site =

When an administrator goes to **Tools → Site Check** and presses **Scan this site**, the plugin requests the site's public pages and, up to a limit, the links and images hosted on the same site. This is a loopback request from your server to itself, like a visitor loading the page. The request includes standard HTTP headers and the user agent "AmplifySiteCheck". No personal data is sent.

= Other sites your pages already link to (opt-in) =

Only if you tick **Also check links to other sites** before that scan, the plugin also requests those external addresses (links and image sources on other hosts) to see whether they still work. It sends a HEAD request first, or a GET request if the server refuses HEAD, up to the scan's link limit, with a size limit on the response. The only data sent is the HTTP request itself (the URL, the user agent above, and standard headers) from your server's IP address. Those requests go to whichever sites your own content already links to or loads images from.

Redirects from your site to another host are followed only when this option is ticked. If it is not ticked, the plugin does not request other hosts and does not follow such redirects.

Because the destination depends on your content, there is no single third-party privacy policy for these checks.

= Link to Amplify =

The results page shows an ordinary link to https://amplify.is ("Get Amplify to fix it"). Nothing is sent to amplify.is unless you click the link and your browser opens the site. The website's own [terms](https://amplify.is/terms) and [privacy policy](https://amplify.is/privacy) apply there.

== Screenshots ==

1. The report: errors, warnings and notes for the pages Site Check read, sorted by severity.
2. An issue with what was found and how to fix it in WordPress.
3. Filtering the report by severity, type of check and page.
4. The start screen before the first scan.

== Changelog ==

= 1.0.1 =
* Clarify in the readme when the plugin requests other sites (only on an administrator-started scan, and only if you opt in).
* Do not follow redirects to other hosts when checking links and images unless that option is ticked.
* Cap the size of GET responses used to check links and images.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.1 =
Clearer description of optional external requests, and link checks no longer follow off-site redirects unless you opt in.

= 1.0.0 =
First release.

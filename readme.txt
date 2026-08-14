=== KS Icon Manager ===
Contributors: konstantinsorokin
Tags: icons, svg, font-awesome, heroicons, bootstrap-icons
Requires at least: 6.7
Tested up to: 7.0
Requires PHP: 8.5
Stable tag: 1.0.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

One icon source for a site: five icon sets downloaded on demand, your own SVG sanitised on upload, every icon drawn inline.

== Description ==

A site that has grown for a few years usually draws its icons half a dozen
different ways — a string in a template, a sprite assembled in the DOM, a CSS
mask, a font class — and no two of them agree on size, stroke or colour. This
plugin replaces all of it with one library, one identifier and one renderer.

The plugin ships no icon files. Four libraries — five sets — are downloaded on
demand at versions pinned in its code, into `wp-content/uploads/icons/`:

* **Heroicons 2.2.0** — 324 drawings in outline and solid, 648 files
* **Bootstrap Icons 1.13.1** — 2078 icons
* **Lucide 1.31.0** — 2025 icons
* **Font Awesome Free 7.3.1** — 2001 solid and 273 regular, 2274 icons
* **Font Awesome Brands 7.3.1** — the same download's 609 company marks, kept as
  a set of their own so a site can switch all of them off in one click

7634 searchable rows in total, about 5 MB of SVG on disk. Your own drawings live
beside them and are rebuilt from a whitelist on upload, never trusted as they
arrive.

Every icon is addressed by one string — `heroicons:academic-cap:outline`,
`bootstrap:alarm-fill`, `lucide:scale`, `fontawesome:house`, `custom:scales` —
and drawn inline, so it inherits the text colour and the text size around it.
Font Awesome is the one library whose drawings are not square, so the plugin
sizes those by height and lets the width follow: they come out as tall as the
text, like everything else.

Where the icons can be used:

* the **Icon** block, in any post or template;
* a picker field another plugin can print into its own metabox or settings
  screen, with `Picker::field()`;
* a theme, with `Icon::svg( 'heroicons:phone:outline' )`;
* the **Icons** admin screen, which searches all 7634 and copies either the
  identifier or a ready PHP call.

Uploads are sanitised by rebuilding the file from an allow list rather than by
matching patterns against it: `script`, `foreignObject`, `style`, `image`, event
handlers, external references and any DOCTYPE never reach the disk, and the
screen reports exactly what was removed.

The full reference — the `Icon` API, the five filters, the REST routes, the
picker arguments and the storage layout — is in README.md in the plugin
directory.

== Installation ==

    cd wp-content/plugins
    git clone https://github.com/kostyasorokin/wp-ks-icon-manager.git ks-icon-manager

Then activate, open **Icons** and press Install next to each set you want.
Activation itself never touches the network: it only creates the directories the
plugin writes to. Font Awesome and Font Awesome Brands come out of one archive,
so Install on either row fills both.

Until at least one library is installed, an admin notice says so and nothing is
drawn on the front end. If the uploads directory is not writable, the notice says
that instead — the download would fail on the spot.

== Frequently Asked Questions ==

= Does uninstalling delete my icons? =

No. The plugin has no uninstall routine at all: deleting it leaves
`wp-content/uploads/icons/` exactly as it was — the downloaded libraries, your
own drawings, the manifests — and leaves its three options
(`ksIconManagerDisabledSets`, `ksIconManagerSets`, `ksIconManagerVersion`) in the
database. Reinstalling picks the same directory back up. If you want the icons
gone, delete that directory yourself.

= Why are the libraries downloaded instead of bundled? =

Because there are 7634 of them — 14 MB of tarball, 5 MB of SVG once unpacked —
and a site uses a few dozen. The plugin stays small, and a library can be updated
by changing one pinned version rather than by reshipping the plugin.

They come from the npm registry — `registry.npmjs.org` — as the tarball npm
publishes, and each archive is checked against a byte count and a SHA-256
recorded in the plugin's code before a single file is written. Not from GitHub:
neither Heroicons nor Bootstrap Icons publishes release assets, and GitHub's
auto-generated tag archives are not byte-stable, so they cannot be pinned to a
checksum. If the site sits behind an egress proxy, `registry.npmjs.org` is the
host to allow.

= How do I add my own icons? =

**Icons → My icons**, then drop `.svg` files onto the upload area. Two sets take
uploads: **Custom icons**, which are recoloured to follow the text like any other
icon, and **Logos**, which are drawn in their own colours and never recoloured —
a repainted brand mark is a defaced trademark.

The file name becomes the icon name, lower-cased and hyphenated, so `Scales
Of Justice.svg` becomes `custom:scales-of-justice`. Uploads into a downloaded
library are refused: that directory is deleted and rewritten whenever the pinned
version changes, and a drawing of yours in it would vanish without a word.

= What happens when I switch a set off? =

It disappears from search, from the block, from the pickers — and keeps
rendering. Switching a set off is a decision about what editors are offered, not
about what is already published; dropping it from the renderer too would blank
icons on live pages with nothing to point at.

The setting is stored as a list of what is off, so a set added later by an update
is available immediately.

= Why are the Font Awesome brand icons a set of their own? =

Because they are 609 company logos — GitHub, Visa, WhatsApp — and using somebody
else's logo is a decision about your site, not a design choice. The CC BY licence
covers the drawings; it grants nothing in the marks themselves, which stay their
owners' trademarks. Keeping them apart means **Font Awesome Brands** can be
switched off on its own, and all 609 leave the pickers at once while the other
2274 Font Awesome icons stay.

= An icon renders as nothing. Why? =

An identifier that does not parse, names a set that does not exist, or has no
file on disk renders as an empty string — deliberately, because an empty square
on a live page tells nobody anything. Switch `WP_DEBUG` on and each distinct
failure writes one line to the error log naming the id and the reason.

= Can I use an icon outside the block editor? =

Yes:

`echo \KonstantinSorokin\IconManager\Icon::svg( 'heroicons:phone:outline', [ 'label' => 'Call us' ] );`

Guard it with `class_exists( 'KonstantinSorokin\IconManager\Icon' )` so a theme
survives the plugin being deactivated. With no `size` argument the icon is 1em
square — 1em tall, for the Font Awesome sets, which are not square — and follows
the text; pass `size` for an explicit pixel size.

== Third-party icon libraries ==

The plugin downloads four icon libraries, five sets. All are permissively
licensed and GPL-compatible, and each licence requires its copyright notice to
travel with the files. Each library's own licence file is copied to
`wp-content/uploads/icons/<set>/LICENSE.txt` beside its icons when it is
installed; the manager screen shows the same information per set.

* **Heroicons** 2.2.0 — npm package `heroicons` — MIT — Copyright (c) Tailwind
  Labs — https://heroicons.com
* **Bootstrap Icons** 1.13.1 — npm package `bootstrap-icons` — MIT — Copyright
  (c) The Bootstrap Authors — https://icons.getbootstrap.com
* **Lucide** 1.31.0 — npm package `lucide-static` — ISC (not MIT) — Copyright (c)
  Lucide Icons and Contributors — https://lucide.dev
* **Font Awesome Free** 7.3.1 — npm package `@fortawesome/fontawesome-free` —
  icons CC BY 4.0 — Copyright (c) Fonticons, Inc. — https://fontawesome.com
* **Font Awesome Brands** 7.3.1 — the same package and the same download — icons
  CC BY 4.0, and the marks themselves are their owners' trademarks —
  https://fontawesome.com

CC BY 4.0 asks for one thing MIT and ISC do not: attribution travels with
**use** — credit and a link to the licence belong wherever the icons are shown,
not only wherever they are stored. That costs you nothing here. Font Awesome
writes the notice as a comment inside every one of its SVG files, the renderer
keeps it, and it survives WordPress's own `wp_kses()` filtering — so any page
that draws one of these icons already carries the credit.

The plugin's own code is GPL-3.0-or-later.

== Changelog ==

= 1.0.0 =
* First release.
* Four pinned icon libraries downloaded on demand from the npm registry, each
  verified against a recorded size and SHA-256 and unpacked selectively. Font
  Awesome's one archive fills two sets — icons and brand marks — so the 609
  trademarks can be switched off without losing the other 2274.
* One identifier syntax, `set:name:variant`, and one inline renderer that rebuilds
  the SVG root: classes merged, sizing left to CSS unless asked for, paint set
  per set, and the accessibility attributes swapped rather than stacked. Icons
  are 1em square, the two Font Awesome sets 1em tall with the width free.
* SVG uploads rebuilt from an allow list, with a report of what was removed.
* Manager screen: search across every set, copy an id or a PHP call, upload,
  rename and delete your own icons, install libraries and switch sets on and off.
* Icon block, reusable `Picker::field()` for other plugins, and two REST routes.
* Five filters: `ksIconManagerSets`, `ksIconManagerHtml`, `ksIconManagerRoot`,
  `ksIconManagerMaxUploadBytes`.

=== EditGate – Client Guardrails for Elementor ===
Contributors: jaypeeperos
Tags: elementor, client, lock, user role, permissions
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: elementor
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lock Elementor pages for clients. Hide risky editor tabs, protect finished layouts and undo unauthorized changes on save.

== Description ==

**Hand off Elementor sites without the 2 a.m. "I broke the homepage" email.**

You built a pixel-perfect page. Your client logs in to change one phone number and drags a section off the page, deletes a container or swaps every font. EditGate stops that from happening.

EditGate is a **client permissions and page locking plugin for Elementor**. It hides the editor controls your clients should not touch, locks the pages you have finished, and checks every save on the server so a broken layout never goes live. Your clients still update their own text and images. You stop doing free repair work.

It loads **nothing on your public website**, so there is no effect on page speed.

= See EditGate in action =

https://www.youtube.com/watch?v=qwvEwwkLmus

= Who EditGate is for =

* **Web design agencies and freelancers** handing finished Elementor sites to clients.
* **Site owners** who let staff, Editors or Shop Managers update content but want the design left alone.
* **Anyone on a care plan or retainer** who is tired of fixing layouts a client changed by accident.

= How it works in three steps =

1. **Pick the client role.** Turn on guardrails for Editor, Author, Shop Manager or any custom role. Start from a 1-click preset.
2. **Protect finished pages.** Lock a page and right-click the widgets the client may edit: choose **Let Client Edit Content**. Everything else becomes read-only.
3. **Hand it over.** The client edits text and images in the normal Elementor editor. The Save Guard puts back anything they were not allowed to change.

= Free features =

* **Role guardrails for every client role.** Hide the Style tab, the Advanced tab and Site Settings for any non-administrator role. Also hides Elementor Pro and AI upsells to keep the editor clean for clients.
* **1-click presets.** Start from Strict Client, Copywriter, Marketing Manager or Junior Designer and adjust it.
* **Unlimited protected pages.** Lock as many finished pages as you like. Clients can't delete, move, duplicate or add elements on a protected page.
* **Let Client Edit Content.** Right-click any widget on a protected page to let the client change its text, images and links, and nothing else.
* **Server-side Save Guard.** Changes the client was not allowed to make are reverted on save, even if someone bypasses the editor. Allowed edits are kept.
* **Site Settings lock.** Global colors, fonts and layout settings in the Elementor Kit are protected on the server.
* **Stale-session protection.** If you change a page's rules while the client is editing, their outdated save is held back instead of overwriting your rules.
* **Automatic snapshots.** A copy of the page is saved just before a restricted user saves. Preview any snapshot and restore it in one click.
* **Client lens.** Flip a guardrail on the EditGate dashboard and see exactly what your client will see.
* **Classic widgets and Elementor V4 Atomic Editor.** Works with both.
* **Zero frontend footprint.** No CSS or JavaScript on your public pages. No remote requests. No tracking.

= EditGate Pro: more control for agencies =

Need finer control, an audit trail or your own branding? [**EditGate Pro**](https://persjay.com/plugins/editgate/) is a separate plugin with three plans.

**Pro**

* **Preview as Client:** see the editor exactly as your client sees it, without logging out.
* **Per-element locks:** Lock Structure, Lock Style & Advanced, or Full Lock on any element, on any page.
* **Per-user overrides:** give one trusted user more (or less) freedom than their role.
* **Snapshot compare:** see a snapshot side by side with the live page before you restore it.
* **Section hiding:** hide individual control sections inside a widget.
* **Global Colors & Fonts only:** clients can only pick from your design system.
* **Approved button styles** and **bulk page protection**.

**Business** (everything in Pro, plus)

* **Editable zones** and **repeatable zones:** let clients add and remove items only inside an area you choose.
* **Post type rules:** lock the layout of every post of a type by default.
* **Paste sanitizer:** strips inline styles from text pasted into the editor.
* **Elementor V4 global class protection.**
* **Audit log** with blocked and reverted events and CSV export.

**Agency** (everything in Business, plus)

* **White-label:** your agency name in lock messages and admin screens, with custom lock tooltips.
* **Profile export / import:** set up guardrails once and reuse them on every client site.
* **Multisite network defaults:** manage guardrails for every site from the network admin.

[See EditGate Pro plans and pricing →](https://persjay.com/plugins/editgate/)

The free plugin on WordPress.org is complete on its own. It contains no locked features, nag screens or trial limits.

== Installation ==

1. Install and activate Elementor.
2. Upload the `editgate` folder to `/wp-content/plugins/`, or install EditGate from the Plugins screen.
3. Activate **EditGate** through the Plugins screen.
4. Go to **EditGate** in the admin menu. Turn on guardrails for your client role under **Role guardrails**, or protect your first page under **Protected pages**.

== Frequently Asked Questions ==

= Does EditGate slow down my website? =

No. EditGate only runs in the WordPress admin, the Elementor editor and when a page is saved. It loads no CSS or JavaScript on your public pages.

= Are administrators restricted? =

No. Administrators always see the full Elementor editor. Guardrails apply only to the roles you turn them on for.

= What happens when a client tries something they are not allowed to do? =

The editor blocks the action and shows a short notice. If the change reaches the server anyway, the Save Guard puts the protected part back and keeps the client's allowed edits.

= How do I let a client edit text on a protected page? =

Protect the page under **EditGate → Protected pages**, open it in Elementor as an administrator, right-click the widget and choose **Let Client Edit Content**. The client can then change that widget's content fields only.

= Can I undo a client's changes? =

Yes. EditGate saves a snapshot right before a restricted user saves. Go to **EditGate → Snapshots**, preview the snapshot you want and click **Restore**.

= Does it work with the Elementor V4 Atomic Editor? =

Yes. The Style and Interactions tabs of atomic elements follow the Style and Advanced tab guardrails, and protected pages work with atomic elements too.

= Does EditGate work on Multisite? =

Yes. Each site keeps its own guardrails. When you delete the plugin with **Clean uninstall** turned on, every site that opted in is cleaned.

= Does EditGate send data anywhere? =

No. The free plugin makes no remote requests and stores everything in your own database.

== Screenshots ==

1. What your client sees: a protected page in Elementor with only the content they may edit.
2. A locked action: the client tried to delete a widget and EditGate blocked it.
3. The EditGate dashboard with the Client lens: flip a guardrail and see what it does in the editor.
4. Role guardrails: choose which Elementor tabs and settings each client role can use.
5. Protected pages: lock finished pages and see which ones are protected.
6. "Let Client Edit Content" in the Elementor right-click menu on a protected page.
7. Snapshots: preview and restore the page as it was before the client's save.

== Changelog ==

= 1.0.3 =
* Changed: The free plugin contains no code for EditGate Pro features at all: no plan checks, no disabled settings and no hidden client preview mode. Pro features live only in the separate EditGate Pro plugin.
* Changed: The free admin screens show only free features, plus one page describing EditGate Pro.
* Security: Page protection data from the editor is sanitized field by field on arrival, and the request URL used to detect REST requests is sanitized.

= 1.0.2 =
* Changed: The WordPress.org version contains only free features. Paid-plan code ships only in EditGate Pro.
* New: Role guardrails work for every non-administrator role on the free plugin (previously one role).
* Changed: "Requires Plugins: elementor" header, so WordPress asks for Elementor before activation.
* Changed: The free version no longer adds a disabled EditGate field to user profile screens.
* Improved: Locked elements (and every element on a protected page) can no longer be dragged in the editor or the Structure panel, and nothing can be dropped into them. Clicking still selects them.
* Fixed: Right-click element locks on classic widgets and containers now apply at once, without clicking Update.
* Fixed: "Hide Pro & AI upsells" now also hides Elementor 4.x upsell banners.

= 1.0.1 =
* Fixed: Network Admin EditGate page (and license activation on Multisite) returned "not allowed to access this page".
* Fixed: Save Guard was skipped for layouts containing quotes or links in text (double-unslashed JSON).
* Fixed: Clients could bypass locked controls by resetting them to default.
* Fixed: Moving a locked element could duplicate it; Elementor command guards now actually block delete/move/duplicate.
* Fixed: Concurrency (agency-changed-rules) check never ran; autosaves and first saves are now guarded.
* New: "Let Client Edit Content" right-click action on protected pages.
* New: Server-side Site Settings (Kit) lock for roles with "Hide Site Settings".
* New: Full multisite-aware clean uninstall.

= 1.0.0 =
* Initial release of EditGate – Client Guardrails for Elementor.

== Upgrade Notice ==

= 1.0.3 =
Cleaner free plugin: only free features, and stricter input sanitizing.

= 1.0.2 =
Role guardrails now work for every role. Roles that were locked before stay off until you turn them on.

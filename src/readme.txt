=== Photo Competition Manager ===
Contributors: donncha
Tags: competitions, photography, voting, shortcodes, member management
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Complete photography club competition platform. Handle submissions, member voting, public voting, email notifications, and beautiful results displays.

== Description ==

Photo Competition Manager provides everything photography clubs need to run professional competitions online. See the [plugin's website](https://photocompetitionmanager.wordpress.com/) for an overview, and how it [compares with the alternatives](https://photocompetitionmanager.wordpress.com/compare/).

**Core Features**

* **Member Management** – Maintain active rosters, assign grades, track member status, and bulk import/update via CSV
* **Competition Setup** – Create competitions from a competition type, which brings its own categories, submission quotas and scoring, with results grouped by the club's grades
* **Secure Submissions** – Members upload via magic-link authentication with automatic file validation, resizing, and quota enforcement
* **Flexible Voting** – Members vote with emailed voting links or a shared password, or external judges score the images with their own private links. A full-screen slideshow shows the images on club nights
* **Results Display** – Full results tables with filtering, responsive top-3 podium displays, and customizable member name visibility
* **Past Competitions** – A public page listing past competitions, each at its own address with a gallery of the images entered. Names are hidden unless you choose to show them, and members choose which of their images appear
* **Members' Entries** – Members ask for a link by email and see every image they've entered, with their scores and positions
* **Email Notifications** – Automated emails for upload confirmations, voting invitations, results announcements, and custom templates with merge tags
* **Setup Wizard** – One-click page creation for upload, voting, results, top-3, member and past competitions pages with pre-configured shortcodes

**Advanced Capabilities**

* **Competition Types** – Run more than one kind of competition, such as the monthly club competition and an annual cup, one at a time. Each type has its own categories, default settings and names for the club's grades. A competition is open to everyone in its type, or only to the entrants you pick
* **External Judging** – Let invited judges score a competition instead of the members. Judges get a private link, Voting Controls shows who has scored, and each image's total is the sum of the judges' scores. Judges can also score live in front of an audience: the slideshow waits for every judge, then shows each image's total. Or they can write a critique of each image for its entrant to read
* **Interclub Competitions** – Make a type's entrants clubs. Each club enters a panel of images per category with each photographer named, with optional substitutes and a limit per photographer. Admins can disqualify entries and promote substitutes, and the results rank the clubs in each grade
* **Voting Controls** – Open/close voting by category, manage voter tokens, track submission and voting status per competition
* **Results Analytics** – View score distributions, voting participation, and competition statistics from the admin dashboard
* **Recorded Results** – Results are fixed when they're published or the competition closes, so deleting a member or changing a grade later doesn't rewrite past competitions
* **Export Tools** – Export results, votes and the list of entrants to CSV, and download the original images as a ZIP
* **Privacy Tools** – Members and judges are covered by WordPress's Export Personal Data and Erase Personal Data tools, the privacy policy guide gets suggested text, and you choose how long logs are kept
* **Repository Pattern** – All data stored in dedicated database tables for performance, portability, and clean separation from WordPress content

**Seven Shortcodes, Unlimited Possibilities**

* `[competition_upload]` – Member upload form with quota tracking
* `[competition_voting]` – Interactive voting interface with live validation
* `[competition_slideshow]` – Full-screen presentation mode for club meetings
* `[competition_results]` – Complete results table with grade and category filtering
* `[competition_top3]` – Responsive podium display showcasing winners
* `[competition_my_entries]` – Members ask for a link by email and see every image they've entered, with their positions
* `[competition_archive]` – Past competitions, each at its own address showing the images entered
* `[competition_registration]` – Registration for competitions with selected entrants, confirmed by email

Perfect for photography clubs, camera clubs, photo societies, and any organization running regular image competitions.

== Installation ==

**Quick Start**

1. Install via the Plugins screen on your WordPress site.
2. Activate the plugin through **Plugins → Installed Plugins**
3. Navigate to **Competitions → Setup Wizard** to auto-create pages with shortcodes
4. Go to **Competitions → Settings** to set the club's grades, email and page addresses
5. Go to **Competitions → Competition Types** to set the categories, quotas and scoring. The plugin starts with one type, "Individual". Add more only if you run different kinds of competition
6. Add your members via **Competitions → Members** (supports bulk CSV import)
7. Create your first competition and start accepting submissions!

**Manual Page Setup**

If you prefer manual control, create pages with these shortcodes:

* `[competition_upload]` – Member submission form
* `[competition_voting]` – Voting interface (voting links, password, or judges' links)
* `[competition_slideshow]` – Full-screen slideshow for in-person voting
* `[competition_results]` – Complete results table
* `[competition_top3]` – Podium-style top 3 display
* `[competition_my_entries]` – A member's own entries, reached by a link they ask for by email
* `[competition_archive]` – Past competitions; switch it on under **Competitions → Settings**
* `[competition_registration]` – People or clubs register for competitions that take registrations (set on a competition's Entrants tab)

**Shortcode Attributes**

* `competition="slug"` – Show a specific competition (results, top 3 and slideshow). The upload and voting pages always use the open competition
* `category="slug"` – The category to show (slideshow, where it's required)
* `hide_names="1"` – Leave out member names, and in interclub competitions the photographers, clubs and club standings (results only)
* `columns="4"` – Gallery columns, 1 to 8 (past competitions only; default 3)
* `show_names="true"` – Say who each image is by, and in interclub competitions the photographer and club (past competitions only; names are hidden without it)

**Building From Source**

This plugin includes compiled JavaScript and CSS assets. The complete source code is available on GitHub:

https://github.com/donnchawp/photo-competition-manager

Source files are located in the `assets/src/` directory. To build the assets:

1. Navigate to the assets directory: `cd assets`
2. Install dependencies: `npm install`
3. For development (watch mode): `npm run dev`
4. For production build: `npm run build`

The plugin uses `@wordpress/scripts` for building and bundling assets. All source code can be reviewed, modified, and rebuilt from the repository.

**Local Development**

Run `make up` to launch the WordPress environment with Mailpit email capture at <http://localhost:8026>.

== Frequently Asked Questions ==

= How do members submit their photos? =

Members receive a magic-link email with a unique upload URL. No passwords or login required. They simply click the link, select their category, and upload their images. The system automatically validates file types, dimensions, and enforces submission quotas.

= Can I customize the voting system? =

Yes. Each competition picks who scores it on its Settings tab:
1. **Voting links** – Each member votes with their own link. Voting Controls can email every member their link for the category taking votes, or a member enters their email address on the voting page to get one. If the competition has a voting password, link voters give it once on their device too, as a check that they're in the room
2. **Password** – Share a single password with all voters, for example at a club meeting while the slideshow runs
3. **Judges** – Invited judges score every image with their own private links, and members can't vote

= How does external judging work? =

Add the judges on **Competitions → Judges**. They aren't members and get none of the member emails. On the competition's Settings tab, set "Who scores" to Judges and pick its judges. Each judge has a private link, which you can email with the Judge link email or open on the night. A judge scores every image in the open category from the competition's score list, and Voting Controls shows which judges have scored. An image's total is the sum of the judges' scores.

= Can judges score live, in front of an audience? =

Yes. On the competition's Settings tab, turn on "Judges score live" before voting starts. Each judge opens their link on their phone, and you start the slideshow from Voting Controls. Each phone shows the image on screen with its score buttons. The slideshow waits until every judge has scored, then shows the image's total score and moves on. The audience sees who has scored as Judge 1, Judge 2 and so on, never names or individual scores.

= Can judges write critiques of the images? =

Yes. On the competition's Settings tab, turn on "Judges write critiques" before voting starts. Judges then get a text box for each image. They don't have to fill in every one. Once results are published, members read the critiques of their own images on their member page and in the Detailed results email. The Critique slideshow shows them beside each image. Neither says which judge wrote what. To edit or remove a critique, open the image's details from the **Results** screen. Judges can't write critiques in a competition they score live.

= What are competition types? =

A competition type holds a kind of competition's categories, default upload, voting and slideshow settings, and its own names for the club's grades, for example "Cup" for Advanced. Every site starts with one type, "Individual", and with one type there's nothing to choose. Add types on **Competitions → Competition Types** when you run more than one kind of competition. Each member has one type, and a competition is open to everyone in its type or only to the entrants you pick from the type's members on its Entrants tab.

= Can clubs compete against each other? =

Yes. Tick "Entrants are clubs" on a new competition type (it locks once a competition has the type). Each club is added as a member tagged with the type and enters a panel of images in each category, naming the photographer of every image. A member has one type, so a club's address can't also enter competitions for individual photographers. The type can allow substitutes and limit how many images one photographer has in a panel. On the Submissions screen an admin can disqualify an entry and promote a substitute. The results show each image as "Photographer — Club" and rank the clubs in each grade by each panel's total and overall.

= How do email notifications work? =

The plugin sends automated emails for key events:
* Upload confirmations when members submit images
* Voting links, emailed to every member from Voting Controls or to a member who asks on the voting page
* Results announcements when competition closes
* Custom templates with merge tags (member names, competition titles, links, etc.)

Configure and customize all templates from **Competitions → Email Templates**. Each email sends the text that screen shows. Upload links, voting links and results emails always send. The voting opened and submission confirmed notifications are off until you switch them on.

Emails going to many members (upload links, voting links, voting opened, results, and results links) are sent 5 at a time by the admin page you sent them from, so a big send can't time out a single request. The page shows progress while they go out, so keep it open until it says they've been sent. If you leave early, a notice on every admin page says where it stopped, with links to carry on without emailing anyone twice or to discard the rest. To change the batch size, define `CLUB_COMPETE_EMAIL_BATCH_SIZE` in `wp-config.php`.

= Can I customize categories and grades per competition? =

Categories, yes. Set the default categories, quotas, and scoring for each competition type in **Competitions → Competition Types**. A new competition starts with its type's, and can override them on its Settings tab without affecting future competitions.

Grades are set once for the club in **Competitions → Settings**, and every competition uses them. A competition type can give them its own names. Renaming a grade renames it in every competition's results, past ones included.

= What happens to past results when a member moves up a grade? =

Nothing. Each entry's grade is recorded with the results, when they're published or, if they never were, the first time they're needed after the competition closes. Moving a member up later doesn't move them in competitions already recorded.

The grade recorded is the member's grade on that day, not the day they entered. So move members up between competitions: after the last competition's results are published, and before the next one opens. A member moved while a competition is running, or before its results are recorded, is recorded in their new grade there.

If a member ends up in the wrong grade in a closed competition, open it on the **Results** screen and choose the grade they entered in under **Grades in this competition**. Their entries in every category move, and the results are ranked again from the same scores. If its close date is later moved into the future, the results are recorded again with everyone's grade at that time, which undoes the correction.

= What if someone loses their magic link or voting token? =

**For uploads:** Use the Upload Link action on the member's row in **Competitions → Members** to copy their link or send it again.

**For voting:** The member enters their email address on the voting page again, and the new link replaces the earlier one. You can also send a member a new link from Voting Controls or the Members screen.

= Can I hide member names in the results? =

Yes. The "competition_results" shortcode has an optional "hide_names" parameter. Set that to 1 to hide the names. In an interclub competition it also leaves out the photographers, clubs and club standings.

= Can members keep their images off the past competitions page? =

Yes. The past competitions page is off until you switch it on under **Competitions → Settings**, and it hides names unless the shortcode has `show_names="true"`. Every member's images show there by default. Members can hide all their images, or one at a time, on their entries page (`[competition_my_entries]`), and an admin can show or hide all of a member's images on the Members screen. The Upload link email's `{archive_info}` tag tells members whether their images show, with a link to their entries page.

= Does it work on mobile devices? =

Yes! All shortcodes are fully responsive and tested on mobile devices. The top-3 podium display, voting interface, and upload forms adapt beautifully to small screens.

= Where do uploaded images get stored? =

Images are stored in `/wp-content/uploads/competitions/{competition-slug}/{category-slug}/`. The plugin validates uploads and makes resized copies and thumbnails. The resized copies lose the photographer's name from their EXIF, IPTC and XMP data. Each file gets a random name, so its address doesn't say whose it is. Files uploaded before version 0.7.0 keep their old names, which include the member's name, but the voting page and slideshow load images by entry ID, so those names never reach voters.

The originals are kept in the media library with their data. They're private, so only administrators and editors see them there. Anyone who has the exact address of a file can still open it.

= Can I export competition data? =

Yes. Visit **Competitions → Export** to download:
* The votes (CSV), with a row for each voter
* The members who uploaded, with their image IDs (CSV)
* The original images (ZIP), optionally deleting them afterwards to save space

The Results screen also downloads a competition's results as a CSV.

= How does the plugin handle members' personal data? =

Members and judges are included in **Tools → Export Personal Data** and **Tools → Erase Personal Data**. Erasing a member deletes their record, entries, links and log entries. Their votes still count, and the plugin removes their name from votes it can match to them. An export includes what judges wrote about the member's images, without saying who wrote it. A judge's export includes the competitions they judge and the scores and critiques they gave, submitted or not, with each image's number but nothing about who entered it.

When members vote with the club password, exports and erasures match the name typed to the member's current name, ignoring case, accents and surrounding spaces. A vote under a different or earlier name won't appear in the export and keeps the name typed after erasure. If two people share a name, the plugin can't tell their votes apart. Votes cast with emailed voting links are unaffected.

**Settings → Privacy → Policy Guide** has suggested text saying what the club holds and why. Choose how long logs are kept in **Competitions → Settings**. By default they're kept forever.

== Screenshots ==

1. A judge scoring a category with their private link
2. The results page, ranked within each category and grade
3. The top 3 in each grade
4. A member's upload page, with their entries and drag-and-drop upload
5. Voting Controls taking a category through the club night, with the judges who have scored
6. The competitions dashboard
7. The Members screen, with each member's grade and competition types
8. A competition type's interclub rules and its own names for the club's grades
9. Club standings in an interclub competition
10. The Results screen, with category statistics, CSV export and a share link
11. A competition on the past competitions page, with each image's position and score
12. A member's entries page, with their positions and the choice of which images show in past competitions

== Changelog ==

= 0.8.0 =
* **Before you upgrade:** the update changes the database, so back it up first. Existing votes don't change
* **Judges' scores are saved as they work:** a judge can stop and carry on later, on any device. Scores don't count until they're submitted. Voting Controls shows how many images each judge has scored, never the scores
* **Live judging:** a new setting, off by default, for judging in front of an audience. Each judge's phone shows the image on screen. The slideshow waits until every judge has scored it, shows the total and moves on
* **Written critiques:** a new setting, off by default, lets judges write about any image while they score it. Entrants read them with their published results, and the Critique slideshow shows them beside each image. Neither says which judge wrote what
* **Judges' personal data:** **Tools → Export Personal Data** now finds judges by their email address. The suggested privacy policy text has changed, so check it if you copied it into your own policy
* **A guide to each competition's steps:** Voting Controls shows what's done and what's next, with a button for the current step. The plugin's other pages show the current step on one line
* **Competitions list:** the open competition has a green **Open** label, and long lists have pages. **Reset Voting** and **Delete** ask you to type the competition's name first
* **Missing pages:** the plugin's pages warn when the Upload, Voting or Results page can't be found or isn't published. Emails that would link to an unpublished page aren't sent, and the message says why
* **Results and Top 3 page addresses** now come only from Settings, for every competition
* **Email:** the plugin no longer changes how your site sends email. If your site relied on its `SMTP_HOST` constant, use an SMTP plugin instead
* **Uploading:** **Upload All** can't enter the same image twice, two entries can go in the same category if there's room, and a removed photo can be chosen again
* **Slideshow shortcode:** anyone who can see the slideshow can stop it, and the X button shows when you're not logged in
* **Fixes:** a competition can't close before it opens, a double click no longer reopens uploads, member import reads Excel's **CSV UTF-8** files, votes can be exported from archived competitions, the logs name archived competitions, the sign-up page says when its email couldn't be sent, and the admin screens work when WordPress translates the "Competitions" menu

Every release, with the full detail of each change, is in [changelog.txt](https://github.com/donnchawp/photo-competition-manager/blob/main/src/changelog.txt).

== Upgrade Notice ==

= 0.8.0 =
Back up your database first. Results and Top 3 page addresses now come only from Settings, so check them there. The plugin no longer sets up your site's email: if you relied on its SMTP_HOST constant, use an SMTP plugin instead.

= 0.7.0 =
Back up your database first. Requires PHP 8.0. The originals in your media library become private, so any used in a gallery on a page or post stop showing there. Links to members' own pages sent before the update stop working.

= 0.6.0 =
Back up your database first. A member now has one type: a member tagged with several keeps a club type if they have one, otherwise the oldest, and each type removed is logged.

= 0.5.0 =
Members voting with emailed links now need the competition's voting password if one is saved. If you've customised the Upload link email, add the new {archive_info} tag to it.

= 0.4.0 =
Back up your database first. This update upgrades the database on the first request, and rolling back to 0.3.0 afterwards loses the competition workflow state.

= 0.3.0 =
Fixes a fatal error on plugin activation. Share competition results with committee members or all members via a secret link before making results public.

= 0.2.0 =
Redesigned voting controls, improved tie handling in scoring, better export formatting, and various bug fixes. All times are now normalized to UTC.

= 0.1.0 =
First public release. After activation, visit **Competitions → Setup Wizard** to create pages and **Competitions → Settings** to configure defaults before launching your first competition.

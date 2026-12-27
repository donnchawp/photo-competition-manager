# 📸 PRD: WordPress Plugin for Photography Club Competitions

**Product Name:**
**Photo Competition Manager** – A WordPress plugin for managing photography club competitions, submissions, and voting.

**Version:** 1.0 (Initial Release)
**Platform:** Self-hosted WordPress (WordPress.org)
**Primary Audience:** Photography club administrators and members
**Prepared by:** [Your Name]
**Date:** [Insert date]

---

## 1. Product Summary

**Goal:**
To provide photography clubs with an easy-to-use system for running periodic photo competitions, managing image submissions by members, facilitating fair voting, and generating results automatically.

**Objectives:**
- Simplify image submission and validation for members.
- Automate competition setup, reminders, and result collation.
- Provide a fair, anonymized voting experience for members.
- Display results cleanly, both in the meeting and online.

---

## 2. Key Features Overview

| Feature | Description |
|----------|-------------|
| **Competition Management** | Create and manage competitions (e.g., “October 2024”). Define open/close dates and categories. Grades are set once for the club, in Settings, and every competition uses them. |
| **Competition Types** | The club defines kinds of competition (e.g. Individual, Juniors), each with its own categories, default settings and grade display names. Every competition belongs to one type. |
| **Entrants** | Members are tagged with the types they belong to. A competition is open to everyone in its type or to selected entrants only. |
| **Interclub Competitions** | A type can say its entrants are clubs. Each club enters a panel of images per category, with optional substitutes and a per-photographer limit, and results add up club totals. |
| **Member Management** | Maintain a separate list of members (not WordPress users). Admins can add/edit members and upload on their behalf. |
| **Image Upload** | Members can upload a set number of images in defined categories (e.g. Colour, Black & White). Images validated, resized, renamed automatically. |
| **Voting System** | Voting opens manually or at a defined time. Members can vote via a mobile-friendly page or QR code link. |
| **External Judging** | A competition can be scored by outside judges instead of members. Judges are kept in their own list, each gets a private link, and members don't vote. |
| **Slideshow Display** | Admin projects images in a timed slideshow view for group voting. |
| **Email Reminders** | Automated reminders and notifications (1 week before, and configurable follow-ups). |
| **Results & Archiving** | Automatically sort and display results by grade. Provide CSV export and HTML results page with top 3 thumbnails per grade. |
| **Security Options** | Public voting link by default; optional per-user or per-competition unique links and upload/voting passwords for tighter access control. |

---

## 3. User Roles & Permissions

| Role | Permissions |
|------|--------------|
| **Admin** | Create/edit competitions, manage members, upload images, configure categories and grades, open/close voting, view/export results, manage email settings. |
| **Member** | Upload images when competition is open, view competition details, vote when voting opens. |
| **Judge** | An outsider chosen for a judged competition. Scores every entry in the open category through a private link; has no other access. |
| **Public Viewer** | View published results after competition closes. |

---

## 4. Functional Requirements

### 4.1 Competition Setup
- Admin can create competitions with:
  - Type (chosen at creation; not asked when the club has one type)
  - Name (e.g., *2024-10*). A `{grade}` in the name becomes each entrant's own grade name on their upload page and in their emails, and the names of every grade that has entries, joined " / ", elsewhere (every grade's name while none has entries).
  - Categories (e.g., Colour, Black & White)
  - Grades (e.g., Beginner, Intermediate, Advanced)
  - Upload start/end dates
- Only one competition can be active at a time. Creating, editing or restoring a competition is refused if its dates overlap another competition's from now on (past overlaps are ignored); a missing open date means "from now" and a missing close date means "never closes". An open competition can be closed early with **Close Competition**.
- Past competitions automatically archived.
- Once a competition has entries, its Settings and Entrants tabs warn that changing its settings now can disrupt it. Once its entries are finalised, the warning says changes can make the printed run order, the ballot and the results disagree, and until voting starts it links to the Finalise entries page to undo finalising. It's only a warning: nothing is refused.

### 4.1a Competition Types
- A **Competition Types** admin screen lists, adds, edits and deletes types. Each type has:
  - A name.
  - Categories with a quota per member (at least one).
  - Default settings: upload limits, voting (who scores and the score range) and slideshow.
  - Grade display names: a type can show a grade under another name (e.g. Cup for Advanced). Members and the public see the display name everywhere; admins see "Cup (Advanced)".
- Settings keeps what applies to the whole club: grades, email, page URLs, voting form layout, who sees results and log retention.
- **Who sees results** is one choice: *Private* (the results and top 3 pages show a competition's results only with its share link, `?share=<hash>`, which members get in the results email, and there are no past competitions), *Public*, or *Public, with past competitions*. New installs start private; an upgrade keeps a club with competitions public, keeps past competitions on where they were, and gives every competition a share link.
- A new competition copies its type's categories and settings and the club's page links. Later edits to the type don't change existing competitions.
- A competition's type can't be changed once it has entries. A type can't be deleted while a competition uses it, or when it is the only type.
- On upgrade the club gets one type, Individual, built from its old settings. Every member is tagged with it, every competition is set to it and open to everyone, and a competition with no categories of its own is given the club's list.

### 4.1b Entrants
- Each member has one type at most. With one type every member gets it automatically. Otherwise the Members screen has a type field, a type filter and a "Change type to" bulk action, and the CSV import accepts a `type` column (`types` in older files) naming one type; a row naming several is skipped. With several types a member must have one: while any active member has none, every admin screen shows a notice counting them, with a link to the Members screen filtered to them. Upgrading to data version 16 gives each member one of their type tags, logging by name any other it takes away: a club type if they have one, since a member tagged with both kinds counted as a club, and otherwise their first tag (the lowest ID).
- A competition's entry setting is **open to everyone in the type** or **selected entrants only**.
- In a selected-entrants competition entrants can be added and removed, and both stop once voting starts. If uploads are open a new entrant is sent their upload link. An entrant can be removed only if they have no entries, which revokes their link. An admin can create a member and enter them in one step.
- A selected-entrants competition can have an **entry fee**: free text such as "€20", charged once per entrant (member or club), with payment instructions that may hold links. The plugin doesn't take payment. With a fee, each entrant is Paid or Unpaid; entrants an admin adds start Paid, and an admin changes it on the Entrants tab at any time, even after voting starts, since payment is often checked afterwards. Unpaid entrants can still upload. With **Leave unpaid entrants' images out of judging** (shown with the fee on the Entrants tab; off unless an admin ticks it, since organisers often decide unpaid entrants case by case; it can't change while entries are finalised, or once voting started without finalising, when its checkbox is disabled) entrants still Unpaid when entries are finalised aren't given a run position, so they're left off the ballot, the slideshow and the results, and voting can't start until entries are finalised. The Finalise entries page marks them "Left out: unpaid" and sums them up before confirming; marking one Paid afterwards leaves them out, and their row says to undo finalising to include them. Until then none of their entries can be reinstated or promoted, and the Submissions screen offers no button to; their member page offers no show/hide choice for them in past competitions. A competition that started voting without finalising finishes without the rule, even if it's ticked or a fee is added then, so nobody drops off a ballot mid-vote. In interclub, an unpaid club loses its whole panel. With the setting off, unpaid entrants are voted on and Voting Controls lists them as a warning only. Without a fee no paid status shows. The fee can't be added or cleared while entries are finalised, though its amount and instructions can change. Clearing the fee keeps each entrant's status, so putting it back restores it. The personal data export lists each fee and whether it was paid.
- A selected-entrants competition can take **registrations**: a switch and an optional "registration closes" day on the Entrants tab. Registration is open while the switch is on, the competition is scheduled or accepting uploads, voting hasn't started and the close day hasn't come; it always closes when uploads close. The `[competition_registration]` page lists every competition open for registration, each with the date uploads open (or, once they have, the date they close), the entry fee if there is one, and a form asking only for an email address, with a notice that the club may email them about future competitions and an unticked box to opt out (see Stopping announcements). An interclub competition's form asks for the club's and always warns that the address must be one only the club uses. Sending the form gives the same reply whoever the address belongs to, and creates nothing: the address is emailed a link, which works for 7 days or until registration closes, and only once it has entered someone. Each address can register for a competition once every 5 minutes. When the registration can't be saved or its email can't be sent, the form says so, keeps no registration, and lets the address try again straight away. The page the link opens has a form to finish signing up, and nothing happens until it's sent (mail scanners open links). A new address gives a name (the club's, for interclub) and a grade the type uses (by the type's names), and finishing creates an active member with them, tagged with the type. An existing member sees their name, which they can correct, and their grade, which they can't change; finishing saves the name and leaves their grade and type alone. A blank name or a grade the type doesn't use is refused on that form, and the link still works. Either way they become an entrant marked Registered, Unpaid when there's a fee, and get the "registration confirmed" email with the fee, how to pay and, while uploads are open, their upload link. Signing up is refused, saying why only on the page the link opens (in place of its form, along with the registration forms, and without using up the link, so it works once an admin fixes the reason), for a member with no type (nothing says whether they're a person or a club), a deactivated member, a member whose grade the type doesn't use, a member of another type (saying so when it's a person's address for an interclub competition or a club's for any other), and when registration has closed. A club is a member tagged with a type whose entrants are clubs. Each confirmed registration emails the organiser (the "registration received" notification, on by default). Every member and entrant a registration creates is logged, and so is a changed name, with the old one. Pending registrations are deleted daily once expired, and covered by the personal data export and erasure.
- The upload link email includes the entry fee and how to pay when there is one.
- Only those who may enter receive upload links and reminders, and only they can upload, through the upload page or the API.
- In a competition open to everyone only active members of the type can ask for a voting link; in a selected-entrants one only entrants can. The "voting opened" email goes to the type's active members with an email when members vote with the password. When voting links are emailed, no "voting opened" email goes out: once categories take votes, an admin presses "Email voting links" on Voting Controls to send every member who may vote, and hasn't yet, one email with their own link for each open category whose links haven't been sent. That works once per category until it's reset, since sending again would replace the links of members part-way through voting. A member asking on the voting page gets one email with a link for each open category they haven't voted in. A member whose link didn't arrive can be sent new ones from Voting Controls or the Members screen. Emailing the results link to all members goes to the type's active members. When members vote with emailed links and the competition has a voting password, a link voter must also give the password before their ballot counts, as a check that they're in the room where it's shown. They give it once per competition on a device, and it's remembered for the night. A blank password means no check, so members can vote from home. Voting Controls shows the password beside the QR code in both modes. The "voting opened" email goes to the type's active members with an email when members vote with the password, and to those who may enter when voting links are emailed. Emailing the results link to all members goes to the type's active members.
- Changing a competition's type before it has entries replaces its categories and type settings with the new type's, keeping its page links. A competition always keeps at least one category.

### 4.1c Interclub Competitions
- A type's **interclub** settings: *Entrants are clubs* (off by default), *Substitutes per panel* (0 = none) and *Most images per photographer in a panel* (0 = no limit). A panel's size is each category's quota. Only the type form changes them; competitions copy them like other type settings. *Entrants are clubs* is shown but locked once a competition, archived or not, has the type, since a member's one type decides whether they're a club.
- A club is a member with an email address. It logs in and uploads like any member.
- Every entry has a free-text **photographer** name and an **entry status**: entered, substitute or disqualified. Only entered entries are voted on, judged and ranked. Existing entries are entered, with no photographer.
- The upload forms ask for the photographer and, when the type takes substitutes, whether the image is one. A panel holds at most the category's quota of entered images and the type's number of substitutes, and no photographer may have more entered images in it than the limit; substitutes don't count, and names match ignoring case and surrounding spaces. A disqualified entry takes no place.
- On the Submissions screen an admin changes an entry's status. Disqualifying is allowed until the results are recorded, even after the category has votes: the entry's votes stay but no longer count, in results or analytics. Promoting a substitute, reinstating a disqualified entry or making an entry a substitute follows the rules for adding one: only before the category's voting starts and while it has no votes, and only within the panel's rules. Every change is logged. Disqualifying a whole club is left to the organiser.
- Results show each entry's score with its photographer and club: as "Photographer — Club" on the results page and the top three, and in separate Photographer and Club columns on the Results screen. Club standings rank each grade's clubs by panel total and by overall total, with dense places (1, 1, 2). A club that skipped a panel that another club in its grade entered is listed without an overall place. The results page and the Results screen show the standings, and each club's results email shows its own panels and place. `hide_names` leaves out photographers, clubs and the standings.
- Image numbers: every image in an interclub competition has its own number within its category, 1 to n, not one per club, so voters can't tell which images come from the same club. Each new image takes a random place among the numbers, so they don't follow the upload order. Moves and removals before finalising or voting close the gaps. Regenerate Random Numbers shuffles each category, and is refused once voting has started.
- The Submissions screen's summary lists the members who may enter the competition, plus anyone else who has entries in it.
- Privacy: an admin can correct or clear a photographer's name at any time. A club's data export lists its entries' photographers and statuses, and the suggested privacy policy explains how photographers' names are held.

### 4.2 Member & Image Upload
- Members are managed internally (custom table).
  - Fields: Name, Email, Grade, Active status.
  - Deactivating a member rewrites their email as `deactivated-<email>.invalid` so it can't be mailed or reused from an export; reactivating restores it.
- Each member receives a unique upload link via email.
- Upload rules per competition:
  - Max number of images per category defined by admin.
  - Only JPEG (.jpg/.jpeg) accepted.
  - Admin defines maximum file size (e.g. 5MB) and pixel dimensions. If the server's PHP limits (`upload_max_filesize` or `post_max_size`) are lower, members see and meet the lowest figure instead; the admin's figure is stored as entered.
  - The drag-and-drop uploader sends one image per request, so a batch is never bigger than a single image. If PHP still drops a request for being over `post_max_size`, both the drag-and-drop uploader and the one-at-a-time form tell the member the image is too big.
  - Optional upload password per competition; when set, members must enter it before accessing the upload form.
  - Plugin automatically resizes oversized images.
  - The image, its thumbnail and the original are stored under random names that say nothing about the member, category or entry. The original's name isn't derived from the image's, so one doesn't lead to the other. Files uploaded before 0.7.0 keep their old names, `username-categoryslug-[counter].jpg` and `…-original.jpg`.
  - Where admins see a file name (the Submissions screen, the results and votes CSVs, and the originals ZIP) it's **`username-categoryslug-entryID.jpg`**, for old and new entries alike. In an interclub competition the username is the club's.
  - If a move would give an entry a name that another entry in the category has, as files from before 0.7.0 can, a numeric suffix is added (`…-1.jpg`), so no move overwrites another entry's image.
  - Members can move their entries between categories on the upload page while uploads are open. All the changes are saved together: quota is checked against where the entries end up, so two entries can swap categories, and if any move fails none of them happen. With two entries and two categories, choosing the other entry's category swaps the two only when that category can't take both.
  - An admin who opens a member's upload link from the Submissions screen can add, remove and move that member's entries after uploads close. Moves stop once either category's voting has started, or once the entry has votes, because votes are stored against the category; reset the category and clear its votes first.
  - A category that already has votes takes no new entries, whether added or moved in, because a new entry was on none of its ballots and the results would compare it with nothing. Resetting a category can keep its votes, so this holds even after a reset; reset it and clear its votes first.
  - Once uploads close, and before any voting, an admin can **finalise the entries** on the competition's Finalise entries page (in the Competitions menu, where it opens on the current or latest-opened competition, and linked from its row on the Competitions screen and from Voting Controls). The page lists the entrants with their entries per category and, when there's a fee, a Paid/Unpaid switch, then previews the run order marked "Not final". Finalising saves each category's run (which entries are judged and the position each is shown at) in the competition's workflow; the ballot, slideshow and archive show entries in that order. After that no entry can be added, moved between categories or made a substitute, entry numbers can't be regenerated, and uploads can't reopen. Disqualifying or removing an entry is still allowed and leaves a gap in the positions; a substitute promoted afterwards goes last, and an entry brought back keeps its position. Reset keeps the run. Undo is allowed until any voting starts. The page prints the run order one category to a page, with no admin chrome, so prints can be sorted and numbered to match; each row shows the position and the image number voters see on the ballot and slideshow. Finalising is optional; a competition that isn't finalised works as before.
  - Images stored in Media Library, tagged with:
    - Competition tag (e.g. `2024-10`)
    - Category tag (e.g. `colour`)
- If user uploads more images than allowed, excess images are numbered sequentially.

**Admin upload:**
Admins can upload or replace images for any member directly from the dashboard.

### 4.3 Image Processing & Storage
- Uploaded images stored in:
  ```
  /wp-content/uploads/competitions/<competition-name>/<category>/
  ```
- Thumbnails generated automatically via WordPress media functions.
- Resized entry images and thumbnails are stripped of author metadata (EXIF Artist/Copyright, IPTC byline, XMP creator) on new uploads, keeping the colour profile. Originals are untouched.
- Each image assigned a random number (1–N) within its category for anonymized presentation.
- Deleting a competition or a member removes their entries first: each entry's row and votes, then its image, thumbnail and original. A deleted competition's folder goes too. A file that won't delete is logged and doesn't stop the removal, but a row that won't delete stops it, and the competition or member is kept.
- An entry's image and thumbnail URLs carry the file's modified time (`?v=`), so a file that changes under the same name shows the new image straight away. Screens show "Image unavailable" in place of an image whose file is missing, and the slideshow leaves it out.
- Originals are private attachments, so WordPress shows them only to people who can read private media (administrators and editors), in the Media Library, the REST API, searches and attachment pages. Upgrade 19 made the existing ones private. A file's own address still opens for anyone who has it.
- Originals can be exported as a ZIP at the size they were uploaded, then discarded to save space. Discarding is refused while any of the competition's categories is accepting votes. An original WordPress won't delete is logged and keeps its place on the entry, so discarding again retries it.

### 4.4 Voting System
- Voting opened manually by admin, one category at a time. A competition (or its type, for new competitions) can instead let **several categories take votes at once**: Voting Controls then shows one list of steps for the whole competition instead of a tab per category: Open Voting opens every category with entries not yet voted on, Close Voting closes them all, and Critique offers each category's critique slideshow, in any order. Members vote from home over several days, so there's no slideshow before or during voting. Categories taking votes or finished are left as they are. A Voting link email saved before 0.7.0 without `{voting_links}` gets the buttons in place of its `{voting_link}` button, or at the end. The "voting opened" email goes out only when a category opens while no other category of the competition is taking votes. Each category taking votes shows the voting dot. The setting can't change once any category's voting has started. Only one competition takes votes at a time either way, and the slideshow and critique still run one category at a time.
- Optional voting password per competition; when set, voters must provide it before submitting ballots.
- Admin may restrict to one vote per device/session.
- Default scoring matrix: 9, 8, 7, 6, 5 (configurable).
- Voting UI configurable between horizontal score buttons (default) or classic dropdown, with per-competition overrides.
- Voters prompted for **Name** before voting; recorded with results.
- Voting page:
  - Accessible via shortcode (e.g. `[competition_voting]`).
  - Mobile-optimized grid of image thumbnails with image numbers.
  - Judges, and members when several categories take votes at once, get a **voting gallery**: selecting a thumbnail opens the image full screen with its number, its score picker and a count of images scored. Previous and next (buttons, arrow keys or a swipe) stay inside the category. Scores set there and on the grid are the same ballot.
  - When several categories take votes at once, submitting a ballot shows the category just completed and takes judges to the next unscored category. Members using the club password also see one category at a time, with links to the other open ones they haven't voted in. After a ballot they're shown the next, with their name and password filled in. Once they've voted in every open category, the page says so once. The last ballot still leads to the thank-you page. Emailed links stay specific to one category.
  - Members voting one category at a time get the grid alone. "Click image to zoom" decides whether a thumbnail opens the full image in a new tab.
  - When a voter leaves with unsubmitted scores, the browser may ask them to confirm. A judge is asked only while a change hasn't been saved to their draft.
- Votes stored in custom database table.
- Images on the voting page and slideshow are served by entry ID (`/photocomp-image/<id>/`, or `?photocomp_image=<id>` on plain permalinks) for every competition, so file names, which contain member names for entries uploaded before 0.7.0, never reach the browser.

#### External judging
- Each competition has a "Who scores" setting: the voting password, members' voting links, or judges.
- Judges live on their own admin screen as a name and email; they are not members. Deleting a judge keeps the scores they submitted without identifying them, and the privacy eraser covers judges.
- An admin chooses the judges for a competition and emails them their links. While a judged competition that hasn't closed has no judges, the Judges, Competitions and Voting Controls screens warn about it and link to where they're chosen. A judge's link (`?judge=<token>` on the voting page) works only while the judge is chosen for that competition and a category is open.
- A judge scores every entry in the open category from the competition's score list, one ballot per judge per category. An entry's total is the sum of the judges' scores.
- In a judged competition members get no voting links and the password doesn't work. They aren't sent "voting opened", and upload emails don't mention voting.
- Public results pages and the results email show only the total and position. Admins can still see individual scores on the Results screen and in the export, where each judge is named, or shown as "Former judge #<id>" once deleted.
- A judge's scores are saved on the server as they work, as a **draft ballot**, so they can stop and open their link again later on any device. Each change saves by itself after a short pause, and the page says "Saved", or why it wasn't. A failed save is tried again. With the page open on two devices, the latest save for each image wins. A ballot submitted from a page that doesn't have the latest is refused, and the page then shows the latest scores to check and submit. Saving is refused once the category is closed or the judge has submitted. Without JavaScript nothing is saved until they submit.
- A draft isn't a vote: totals, results, exports, awards and slideshows ignore it, and closing voting never submits it. Submitting still needs every image scored, is final, which the page says beforehand, and deletes the draft. A draft is also deleted with the judge, the entry or the competition, when the judge is taken off the competition, and when a reset clears the votes. Scores for entries no longer on the ballot, or no longer in the score list, aren't filled in or counted.
- The Voting Controls screen shows which judges have scored the open category, and for the others how many images their draft has scored ("Draft: 32 of 40 scored"), never the scores. It shows this only when one category takes votes at a time. Voting can be closed whatever it says.
- **Judges score live** (a type setting, off by default; a new competition copies it, and its Settings tab can change it until voting starts in any category) is for judging in front of an audience, one category at a time. It shows only when judges score, and can't be combined with several categories at once.
  - Voting Controls runs the slideshow in a **Judge Live** step. It starts at the first image, in run order, that's missing a score. Along the bottom are "Judge 1", "Judge 2" and so on, ticked as each scores; it never shows a name or a judge's score. It waits, with no time limit, until every judge has scored, then shows the image's total score for the slideshow duration, or until Space is pressed when that's 0. A total that changes is shown for its full time again. When the time is up, the image stops taking scores and the total is checked once more before the slideshow moves on, so a change at the last moment is either shown to the room or refused. Left arrow goes back to earlier images, whose scores can then be changed. The last total stays up, with a message that it was the last image, until the slideshow is stopped; leaving full screen then stops it too. Stopping updates the page's count of each judge's scores. An image disqualified partway is skipped.
  - A judge's private link shows the image on screen, its number, the score picker and "You're Judge 2", and moves on with the slideshow. A score saves as soon as it's tapped, can be changed until the slideshow moves on, and is refused for any image that isn't on screen. A change that arrives too late says so, and which score stands, on the next image. The page never shows the total. With no slideshow running, or 10 seconds after one's browser closes, it says "Waiting for the slideshow". The link can be opened on another device partway.
  - A second slideshow, started in another window, takes over and the first one stops.
  - Judge numbers follow the order judges were added to the competition, and stay theirs whoever else is added or taken off. Voting Controls shows each beside the judge's name.
  - Closing voting, or the competition, saves every judge's ballot. It's refused while any image lacks a score, and says how many do.
  - If the close date passes before voting is closed, a category with every score in is closed by itself before its results are first worked out, so the totals the room saw are the results. With scores missing, results can't be published until the close date is moved on and judging is finished.
  - Voting can't open without judges chosen. While the competition is open and a category is taking votes, judges can't be added to the competition, taken off it or deleted.
  - After a reset that kept the votes, the category can't be judged live again until they're cleared.
- **Judges write critiques** (a type setting, off by default; a new competition copies it, and its Settings tab can change it until voting starts in any category, or while votes are kept after a reset) lets each judge write a critique of each image. It shows only when judges score, and can't be on together with **Judges score live**.
  - The judging page has a text box for each image, under its thumbnail and full screen, both editing the same text. It's optional plain text of up to 1,000 characters, with a counter; the server refuses longer text and the page keeps what was typed. The page counts them: "12 of 40 written". Arrow keys and swipes in the box don't change the image.
  - Critiques are saved in the draft ballot after a pause in typing and when the page is hidden, with or without a score, and are submitted with the scores, all or none. The judge can't change them afterwards. A ballot is refused when a critique was changed on another device since the page opened, as for a score, and the page shows the latest text.
  - Entrants read the critiques of their own images once results are published: on the member page, where they stay once the competition is archived, and in the Detailed results email. An entry without a position shows them too. Each is separate, with nothing to say which judge wrote it. Hiding results hides them. In an interclub competition the entrant is the club. The public results pages, top three, past competitions and the "Results published" email never include them.
  - The Critique slideshow, and its replay once the competition is complete, shows an image's critiques in a panel beside it, without names or numbers; an image without any fills the screen. It works before results are published. The server refuses critiques to any slideshow until voting has closed in the category, and no other slideshow shows them.
  - The image details page on the Results screen shows each critique with its judge, and an admin can edit or remove it at any time, but not add one. The original isn't kept. The log says who changed one, when and for which image, not what it said. Only admins see that a critique was edited.
  - Deleting a judge keeps their critiques, which admins then see under "Former judge #<id>". Deleting the entry, member or competition, or a reset that clears the votes, deletes them. A member's personal data export includes the critiques of their images, not who wrote them.
- Voting Controls starts a judged category at Open Voting. The preview slideshow is an optional button beside it, not a step.
- A type's **Give awards** setting (off by default; a new competition copies it, and its Settings tab can change it) has the judges give awards in each category and grade. The type lists the awards: up to 10 names of up to 40 characters, which can be added, removed, renamed and reordered, and can repeat. Until a club changes it, the list is **Gold, Silver, Bronze, Honourable Mention 1 and Honourable Mention 2**. A new competition copies the list, and its Settings tab can change it; changing the type's later leaves the competition's alone. Once any award has been given, awards can be renamed and reordered but not added or removed until the ones given are cleared, or at all once results have been published. Blank names are skipped, and a list with none left goes back to the default. It works whoever scores. The judges in the room decide, and the organiser enters their picks on the **Awards** page, in the Competitions menu after Results while any competition gives awards. It has a button for each category and grade with how many awards are given (3/5), green once it has them all, a summary of the awards that stays on screen, and a shortlist of the top scores: every image at each score, highest first, until there is at least one for each award, so ties are never split. Images show their number and total score but no names, as the judges see the page. Under each image is a button for each award, in the list's order; one click gives the award, and clicking it again takes it away. Until the awards are locked, an image without one has a thin red line around it, as on the voting page. An image holds one award at most. Giving an image an award that another holds swaps the two images' awards, or moves the award when the image had none; an image that has dropped off the shortlist loses its award instead of swapping. Clicking an image opens it full screen with the same buttons, previous and next. The number keys give awards from the keyboard in the list's order, 1 to 9 and then 0 for the tenth. The five default awards keep their badge colours when renamed; every other award has one neutral colour. Each change is saved without reloading the page, and **Undo** reverses the last one until results are published, votes are cleared or another category or grade's awards are changed.
- Results of a competition that gives awards can't be published until every category and grade has all its awards, or one per image when it has fewer images than awards; the refusal names what's missing. If correcting a member's grade leaves two images in a grade with the same award, its slot is empty until the organiser gives it again. The first time results are published locks the awards, and neither hiding the results nor resetting the competition unlocks them. If a member's grade is corrected after that, an admin can change the awards of the old and new grades in each category the member entered, on the Awards page; every other grade stays locked. Until then, a reset that clears votes clears their awards. The results page shows each award beside the image's score while results are published; opened from the share link before then, it shows scores but no awards.

### 4.5 Slideshow Display
- The `[competition_slideshow]` shortcode puts a slideshow of one category on a page. Anyone who can see the page can start and stop it: Stop, Escape, the X button and leaving full screen all end it.
- Displays images full screen with:
  - Image number overlay: the image number, the same one the ballot and results show.
  - Counter ("3 / 12"): the run position. Once entries are finalised it's the saved position, so a gap left by a disqualified or removed entry shows as a skipped number.
  - Auto-advance timer (default 10 seconds; configurable).
  - Manual controls: pause, next, previous, repeat.
- Designed for projection during in-person meetings.
- **Score slideshow**: once every category is done, Voting Controls has one **Show scores** button for the whole competition. It plays every category in run order, grade by grade in the results page's order, with each image's category, grade and total score, using the slideshow duration. It starts again after the last image until Escape is pressed or full screen is left. No positions and no judges' scores. The server refuses its slides until voting has closed in every category with entries. In an interclub competition each image also shows its club, never the photographer. Other competitions show no names.

### 4.6 Email Notifications
- Automated reminders via `wp_mail`:
  - 1 week before competition opens.
  - Configurable follow-ups.
  - Upload link included.
- Admin can:
  - Edit templates (subject, content, timing). Only edited templates are stored; the rest follow their default text, so improved defaults reach them. Each template card says when it is edited and has a Restore default button that fills in the default text for the admin to save.
  - Send manual reminders.
- Optional QR code in email linking to voting page when open.
- Page links (voting, upload and results pages) follow one rule everywhere: the competition's own page (upload and voting only), then the club's, then a published page holding the matching shortcode. A saved address on this site with no published page behind it counts as no page (one that WordPress redirects, because its page was moved under another, still works): nothing further is tried, and a warning on every plugin screen says where to correct it. When none is found, nothing guesses a page: an upload link isn't sent and says why, and opening voting still opens it but tells the admin that members weren't emailed.

### 4.7 Results & Archiving
- Admin dashboard displays live results (averages or totals).
- Sorting by:
  - Category
  - Grade
  - Score
- Results exportable as CSV (final results only).
- **Results Display Shortcodes:**
  - `[competition_results]` - Complete results table grouped by grade, sorted by score
  - `[competition_top3]` - Top 3 winners per grade with podium-style display
- HTML results page automatically generated per competition.
  - Shows top 3 winners per grade with thumbnails and scores.
- Archive page lists all past competitions with links to their results.
- **Member page:** `[competition_my_entries]` - a member types their email address and is sent a link, valid for 7 days and only on the site that sent it, to every image they've entered, with total score, position and any critiques judges wrote where results are published. While past competitions are on, the page has Show / Hide for all their images and for each one that could appear there, saved as each changes (through the `photo-comp/v1/member-visibility` REST route, authorised by the link's key) or with a Save button without JavaScript. The Upload link email's `{archive_info}` paragraph says whether their images show and links to this page; admins can show or hide all of a member's images on the Members screen. The page also has On / Off for emails about future competitions, saved the same way through `photo-comp/v1/member-announcements`.
- **Stopping announcements:** announcements, emails about competitions that haven't opened yet, are the only emails a member can stop. Each member has an unsubscribe link (`/?photo_comp_unsubscribe=<key>`) that needs no login or page set up by the club. Its key is signed with the site's salts, never expires, and stops working if the salts change. Opening it changes nothing; its button, or a mail app's one-click unsubscribe POST (RFC 8058), stops announcements. The Members screen marks and filters members who stopped them, and the edit form has a "Subscribe to newsletter emails" box to stop or start them when the member asks. Someone signing up can opt out on the registration page: the choice waits with their registration and is applied when they finish, for a new member or an existing one. Ticking the box on a second request within the 5-minute wait applies to the link already sent. Leaving it unticked changes nothing, so it never starts announcements again. The "registration confirmed" email's `{announcement_info}` paragraph repeats the notice with the member's unsubscribe link, and is empty for a member who has stopped them. The Members screen reminds an admin to tell people they add by hand. The choice is in the member's data export.
- **Sending announcements:** an admin sends one from Competitions → Send newsletter. The page offers only competitions that haven't opened, and shows how many members would be emailed and the email as the first of them would get it. It goes to the active members of the competition's type who haven't stopped announcements and, in a selected-entrants competition, aren't entrants yet. The email (Newsletter, on the Email Templates screen) gives the open and close dates, the entry fee (but not how to pay it, which only entrants are told), and a button to the registration page or, when everyone in the type may enter, the upload page; it can't be sent while the page it needs doesn't exist. Every one has the member's unsubscribe link, added at the end if the saved template has lost it, and the one-click unsubscribe headers. It's an email job, sent in batches while the page is open and finished by WP-Cron if it's closed. Each member is checked again when their turn comes, so nobody who has unsubscribed or entered since is emailed, nor anyone once the competition opens. The page shows each time a competition was announced and to how many, so a resend that fails doesn't hide the send that worked, and announcing it again needs a box ticked. While one is being sent it links to the progress instead.

---

## 5. Non-Functional Requirements

| Category | Requirement |
|-----------|--------------|
| **Performance** | Must handle 100+ members and 500+ images without timeout. |
| **Security** | Validate uploads; prevent malicious file types; optional token-based voting links. |
| **Compatibility** | WordPress 6.5+, PHP 8.0+, MySQL 5.7+. |
| **Responsiveness** | Upload and voting pages optimized for mobile. |
| **Accessibility** | Compliant with WCAG 2.1 AA where feasible. |
| **Localization** | Strings translatable via `.pot` file. |
| **Data Privacy** | Store only name, email, grade and their email and display choices for members; no external data sharing. WordPress's Export and Erase Personal Data tools cover members, and the plugin suggests privacy-policy text in the Policy Guide. Export and deletion match password votes by current name alone, ignoring case, accents and surrounding spaces. Votes under a different or earlier name are missed and keep the name typed. People with the same name cannot be distinguished. Votes cast with emailed links are unaffected. |

---

## 6. Data Model (simplified)

### Tables
- `wp_photocomp_members`
  - id, name, email, grade, active, type_id (the member's one competition type, or null), created_at
- `wp_photocomp_membermeta`
  - meta_id, photocomp_member_id, meta_key, meta_value; per-member settings that aren't part of who the member is, read and written through WordPress's metadata API with the meta type `photocomp_member` (the `Member_Meta` class). Added by upgrade 17. A member's rows are deleted with the member. Keys: `announcements_stopped` (`1` while the member has stopped all announcements; a narrower choice, or an email format, would be a key of its own).
- `wp_photocomp_competition_types`
  - id, name, settings (categories and default settings), grade_names (display names by grade), created_at, updated_at
- `wp_photocomp_member_types`
  - member_id, type_id; type tags from before data version 16, when a member could have several. Upgrade 16 copies one tag onto each member's row (a club type first, otherwise the lowest ID). The table stays, but nothing reads or writes it after that, so a downgrade sees the tags as they were at the upgrade and loses type changes and members added since.
- `wp_photocomp_entrants`
  - competition_id, member_id, paid, source, created_at; the selected entrants of a competition, primary key on the pair. Used only when the competition's entry mode is selected entrants. `paid` (default 1) counts only while the competition has an entry fee. `source` is `admin` or `registration`; a registered entrant starts unpaid.
- `wp_photocomp_registrations`
  - id, competition_id, name, email, grade, token_hash, expires_at, created_at, stop_announcements; a registration waiting for its emailed link to be used. `name` and `grade` are empty (except in rows from before 0.7.0), as they're given on the link's page. Only the key's SHA-256 hash is stored. `stop_announcements` (added by upgrade 18, default 0) is whether they opted out of announcements. Deleted when they finish signing up, and daily once expired. A refused one stays, so its link works once the reason is fixed.
- `wp_photocomp_competitions`
  - `type_id`: the competition's type; `entry_mode`: `all` (everyone in the type) or `selected`
  - `entry_fee` ('' for none) and `payment_instructions`: an optional entry fee, counted only for `selected`
  - `registration_open` and `registration_closes` (null for none): whether a `selected` competition takes registrations, and until when
  - Date normalization for open_date, close_date
  - `settings`: the competition's configuration (categories, upload limits, voting options)
  - `workflow`: uploads closed, results published, each category's voting stage, and once entries are finalised, each category's run (entry ID → run position), and the awards (entry ID → award), whether they're locked, the grade each entry was in when they were, and what Undo puts back; also when it was last announced, the email job, how many members it was for and the sends before it that reached anyone. Only `Competition_Workflow` reads or writes it, so saving settings can't change it.
- `wp_photocomp_images`
  - id, member_id, competition_id, category, filename, random_number, created_at
- `wp_photocomp_votes`
  - id, competition_id, category, voter_name, voting_token_id, judge_id, image_id, score, critique, critique_edited_at, created_at
  - `critique` is null when the judge wrote none. `critique_edited_at` is when an admin last changed or removed it.
  - A voter gets one vote per image: unique keys on (image_id, voting_token_id) and (image_id, voter_name) refuse a second ballot, which the voting page reports as already voted.
- `wp_photocomp_recorded_results`
  - id, competition_id, category, entry_id, member_id, grade, total_score, vote_count, position, created_at
  - One row per entry, written when results are published, or the first time they're needed once the competition has closed. Results are read from here from then on. Deleting the entry or member sets its ID to null and keeps the row, so nobody else moves; a unique key on (competition_id, entry_id) stops two requests recording a competition twice.
- `wp_photocomp_voting_tokens`
  - id, member_id, competition_id, category, token_hash, expires_at, first_accessed_at, sent_at, created_at
  - A member has one token per competition and category: a unique key on (member_id, competition_id, category). Asking for a voting link again renews it with a new hash and expiry, so the old link stops working and the member's ballot stays with the token. A link works until the competition closes, or for a week when it has no close date, and moves with the close date when that changes.
- `wp_photocomp_judges`
  - id, name, email, created_at, updated_at
- `wp_photocomp_competition_judges`
  - id, competition_id, judge_id, judge_number, token, sent_at, created_at
  - A judge has one row, and so one link, per competition they are chosen for: a unique key on (competition_id, judge_id). Removing the row stops the link working. A judge's votes carry their `judge_id`, with a unique key on (image_id, judge_id) allowing one score per entry.
- `wp_photocomp_draft_scores`
  - id, competition_id, category, judge_id, image_id, score, critique
  - Judges' draft ballots, one row per judge and image: a unique key on (image_id, judge_id). `score` is null once cleared, or when only a critique is written. Apart from the votes, so nothing that counts votes can count a draft.

---

## 7. Shortcodes

| Shortcode | Description |
|------------|-------------|
| `[competition_upload]` | Member upload form for the active competition. |
| `[competition_voting competition="slug"]` | Public/mobile voting interface. |
| `[competition_slideshow competition="slug" category="slug"]` | Slideshow of one category, for anyone who can see the page. |
| `[competition_results]` | Complete results table for the latest competition with visible results; while results are private, only with that competition's share link. |
| `[competition_results competition="slug"]` | Complete results table for specific competition. |
| `[competition_top3]` | Top 3 winners per grade for the latest competition with visible results; while results are private, only with that competition's share link. |
| `[competition_top3 competition="slug"]` | Top 3 winners per grade for specific competition. |
| `[competition_my_entries]` | Member page: asks for an email address and sends a link to every image the member has entered, where they choose which show in past competitions. |
| `[competition_archive]` | Past competitions with published results, each at `<page>/<competition-slug>/`, leaving out images their members hide. `show_names="true"` shows who each image is by. Off unless Settings → Results is *Public, with past competitions*. |

### Results Display Features

**`[competition_results]`** - Complete Results Table
- Groups results by member grade, in the club's grade order
- Sorts by total score (highest to lowest); tied entries share a position (1, 1, 2)
- Leaves out ungraded entries; the admin Results screen lists them with a warning
- Once results are published, or the competition has closed, shows the recorded results: a member deleted since shows as "Former member" in their place, without an image
- Shows position, image thumbnail, member name, category, score, and vote count
- Shows an image's award beside its score when the competition gives awards
- Responsive table design with mobile-friendly layout
- Clickable thumbnails link to full-size images

**`[competition_top3]`** - Top 3 Podium Display
- Shows the entries in positions 1 to 3 for each grade, which can be more than three images when there are ties
- Podium-style layout with 1st, 2nd, and 3rd place styling
- Visual distinction with gold, silver, and bronze colors
- Displays image thumbnails, member names, categories, and scores
- Responsive design that stacks vertically on mobile devices

---

## 8. Admin Dashboard

Sections:
1. **Dashboard** – Overview of current competition and recent activity.
2. **Competitions** – Create/edit competitions, set parameters, manage entrants.
   **Competition Types** – Define types, their categories, default settings and grade display names.
3. **Members** – Add/edit/import members, upload for members.
4. **Images** – View all images uploaded per category/member.
5. **Voting** – Start/stop voting, monitor live results.
6. **Emails** – Configure and send reminders.
7. **Results** – View/export results, publish top 3 by grade.
   **Awards** – Enter the judges' awards, for competitions that give them.
8. **Archive** – Browse previous competitions and results.

---

## 9. Future Enhancements (Post v1.0)
- Support for multiple simultaneous competitions.
- Optional anonymous voting (no name required).
- Integration with Google Drive or Dropbox for image backup.
- REST API endpoints for external integration.
- Automatic watermarking.

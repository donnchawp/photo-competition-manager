# Photo Competition Manager

Runs a photography club's monthly competitions: members upload images, members or judges score them, and results are published by category and grade. A club can run more than one kind of competition, each a competition type with its own members, categories and settings.

## Language

### Members

**Grade**:
A member's skill level, such as Beginner, Intermediate or Advanced. Members compete only against others in the same grade. The club defines one list of grades. A competition type uses all of them unless it's set to leave some out, and must use at least one. A member whose grade a competition's type leaves out can't enter its competitions: they get no upload links and the upload page tells them why. Leaving a grade out stops only new entries; entries already in it, and results, still show it. Every member has exactly one grade from that list, and a member without one is a data error. Renaming a grade keeps its members in it, and a grade can't be removed while any member holds it. A competition type can show a grade under another name, such as Cup for Advanced. Members and the public see that name everywhere, and admins see it with the grade's own name, as "Cup (Advanced)". The grade itself, its order and its members are unchanged. A member's grade belongs to the club, so the member forms list every grade and explain how each type that differs names or leaves out grades. A `{grade}` in a competition's title becomes each entrant's own grade name on their upload page and in their emails, and elsewhere the names of every grade that has entries, joined with " / ", or the names of every grade the type uses while none has entries.
_Avoid_: Level, class, division

**Type tag**:
The link between a member and the competition type they belong to. A member has one type at most, and it decides which competitions they can enter and whether they're a club or a person. With one type every member carries its tag automatically. With several, a member must have one: while any active member has none, every admin screen says how many and links to them. Admins set a member's type on the Members screen, for one member or many at once, and by a `type` column in a CSV import (`types` in older files): the sixth column in a file without a header row. A row naming several types is skipped. The import says how many new members it left with no type. Registration never changes a member's type: a member with none is refused, since nothing says whether they're a person or a club, and so is a member of another type.
_Avoid_: Membership, group

**Deactivated member**:
A member who has left but whose record and history stay. They get no upload or voting links, can't upload or vote, and can't be added as an entrant or register; an admin can make them active again.
_Avoid_: Archived member, former member (that's a deleted one)

**Deleting a member**:
Deleting the member's record, whether an admin does it from the Members screen or for an erasure request. Their entries, with their images and originals, go, and so do their links, settings and every log entry about them. Votes matched to the member lose their name but still count, so the scores of every competition they voted in don't change. A password vote under a different or earlier name keeps the name typed (see Voter). A member can be deleted while voting is open; their entries leave that category's ballot, as a disqualified entry would.
_Avoid_: Erasing (except for WordPress's own tool), removing a member

**Member page**:
A member's own page listing every image they've entered, from every competition, newest first or best position first. Position and total score show once a competition's results are published. Entries in an archived competition are listed without their image. A member asks for a link to it by typing their email address on the page; the reply doesn't say whether the address is a member's, and each address can only ask once every few minutes. The link works for 7 days, and only on the site that sent it. Deactivated members can ask for one too and see the same page. While **Past competitions** are on, the page has Show / Hide for all their images and for each one that could appear there; each choice saves as it changes (or with a Save button without JavaScript), and only a POST changes one, since mail scanners open links. The page always has On / Off for emails about future competitions (see **Announcement**), saved the same way.
_Avoid_: My account, profile (there is no login)

**Past competitions**:
The public page listing competitions whose results are published, newest first, each at its own address (the page's address followed by the competition's slug) showing its entered images, category by category, in ballot order. A competition that closed without its results being published joins it once they're published from the Results screen; the competition still running is published from Voting Controls. The club switches it on by choosing public results with past competitions (see **Public results**), and chooses whether it shows positions and scores; names show only when the page asks for them. An archived competition isn't in it. A member can hide all their images from it, or single images; an image shows only while the member shows their images and it isn't hidden itself. In an interclub competition the member is the club.
_Avoid_: Gallery. The shortcode and code call it the archive (`[competition_archive]`); in prose say "past competitions" so it isn't mistaken for an **Archived** competition, which is never in it.

### Competitions

**Competition type**:
A kind of competition the club runs, such as Individual or Juniors, with its own name, categories, default settings, grade display names and the grades it uses. Its settings cover upload limits, voting (who scores and the score range) and the slideshow. A type has at least one category, and the club has at least one type. A competition belongs to one type, chosen when it is created; with only one type there is nothing to choose. The competition copies the type's categories and settings, and the club's upload and voting page links, so editing the type later changes only competitions created afterwards. The results and top 3 page links always come from Settings. A competition's type can't be changed once it has entries; changing it before then replaces the competition's categories and type settings with the new type's and keeps its page links. A type can't be deleted while a competition uses it, or when it is the club's only type. The club's grades, email settings, page links, voting form layout and log retention stay in Settings and apply to every type. A club upgraded from before types has one type, Individual, built from its old settings: every member is tagged with it and every competition belongs to it, open to everyone.
_Avoid_: Competition kind, series, league

**Category**:
A kind of image a competition accepts, such as Colour or Black & White, with a quota of entries per member. Entries are voted on and ranked within their category. Each competition type defines a list of categories, and a new competition starts with a copy of its type's list. A competition can change its own list, which then replaces its type's, but it must keep at least one category. A competition from before types that had no categories of its own was given the club's old list when the club upgraded.
_Avoid_: Section, class

**Entry**:
An image a member has entered in one category of a competition. It has an entry image (resized for voting and the slideshow), a thumbnail, and an original.
_Avoid_: Submission, image (for the record)

**Entrant**:
A member who may enter a competition. A competition is either open to everyone in its type, where every active member tagged with the type is an entrant, or for selected entrants only, where an admin picks them from the type's active members. Either way an entrant's grade must be one the type uses. In a selected-entrants competition an admin can add and remove entrants, and both stop once voting starts. If uploads are open, a new entrant is sent their upload link. An entrant can be removed only if they have no entries, and removing one revokes their link. An admin can create a member and enter them in one step. Only entrants get upload links and reminders, and only entrants can upload, on the upload page or through the API. In a competition open to everyone only active members of the type, in a grade it uses, can ask for a voting link; in a selected-entrants one only entrants can. When voting opens, the "voting opened" email goes to the type's active members with an email when members vote with the password. When voting links are emailed, those who may enter (the entrants, in a selected-entrants competition) are sent their voting link instead, and no "voting opened" email. Emailing the results link to all members goes to the type's active members.
_Avoid_: Participant, contestant

**Registration**:
How someone makes themselves an entrant in a selected-entrants competition, without an admin, while the competition takes registrations. The page asks only for an email address (the club's, in an interclub competition) and gives the same answer whoever the address belongs to, emailing a link to finish signing up, which works for 7 days or until registration closes, whichever comes first. If the email can't be sent the page says so, for any address, and they can try again straight away. Nothing counts until they finish from the page the link opens. There, an email address that already belongs to a member shows that member's name, which they may correct, and their grade, which they can't change: finishing saves the name and adds the member as an entrant, and the grade and type stay as an admin set them. A new address gives a name and a grade the type uses, and finishing creates the member with the competition's type and enters them. In an interclub competition the club signs up, and its grade is the one it enters, such as Cup or Shield. Users see "Sign up"; the domain term stays Registration. An email address belongs to one member, so it can't be both a person's and a club's: a registration for an interclub competition is refused when its address belongs to a member who isn't a club, and one for an individual competition when it belongs to a club. The page the emailed link opens says why, in place of its form and above the registration forms, so only the address's owner learns it; the link isn't used up, so it works if an admin fixes the reason before it expires. It is refused too when the address belongs to a member with no type, to a deactivated member, or to a member whose grade the type doesn't use. Registration is open from when the competition is created until uploads close, unless an admin closes it earlier. Someone who finishes signing up while uploads are open gets their upload link in the confirmation email. When uploads open, every entrant of a competition that takes registrations who hasn't been sent an upload link, whether they registered or an admin added them, is emailed one automatically: once, so reopening uploads or moving the open date after it sends nothing more. Competitions open to everyone in their type have no registration.
_Avoid_: Enrolment

**Entry fee**:
An optional amount a competition charges each entrant once, whether a person or a club, with instructions on how to pay. The plugin doesn't take the payment. Each entrant in a competition with a fee is Paid or Unpaid, and an admin marks them paid after checking. An unpaid entrant can still upload. A competition can leave unpaid entrants out of judging (off unless an admin turns it on, as organisers often decide case by case): entrants still Unpaid when its entries are finalised get no run position, so they aren't on the ballot, in the slideshow or in the results, and voting can't start until entries are finalised. Paying afterwards doesn't bring them back, nor does reinstating or promoting one of their entries; undoing finalising does. A competition that started voting without finalising finishes without the rule, even if a fee is added then, and the setting can't change then. A fee can't be added or cleared while entries are finalised. Otherwise what happens to non-payers is the organiser's decision.
_Avoid_: Subscription, membership fee

**Interclub competition**:
A competition whose type says its entrants are clubs. Each club is a member with an email address that logs in and uploads like anyone else. A club enters a panel in each category: as many entries as the category's quota, plus up to the type's number of substitutes. Every entry names its photographer, and the type can limit how many entries in a panel one photographer may have (0 for no limit). Only the panel counts towards that limit; substitutes don't. The type's interclub settings are copied into each new competition like its other settings, and only the type form changes them. Whether a type's entrants are clubs can't change once a competition, archived or not, has the type, since whether a member is a club follows the type; to run competitions the other way, make a new type. Every image has its own number within its category (1, 2, 3, … up to the number of images there), where a member in an individual competition has one number for all their images. Otherwise a club's images would share a number, and voters could tell which images came from the same club. A new image takes a random place among its category's numbers and the ones above it move up, so the numbers never follow the order the images were uploaded in. When an image moves to another category, or is removed before the category is voted on, the numbers above it move down. Regenerating the numbers shuffles each category again, and isn't allowed once voting has started.
_Avoid_: Team competition, "club" on its own (the club is whoever runs the site)

**Panel**:
A club's entries in one category of an interclub competition.

**Club standings**:
How an interclub competition's clubs rank within each grade. A panel's total is the sum of its entries' total scores, and a club's total adds up its panels. Both are ranked with dense positions (1, 1, 2), like entries. A club needs a panel in every category that any club in its grade entered to get a total and a place. A club that skipped one is listed after the placed clubs, with its other panels still ranked. The standings come from the recorded results once they're recorded, so they don't change afterwards. Ungraded clubs, and clubs deleted since, are left out. The results page and the Results screen show every grade's standings, and each club's results email shows its own panels and place, out of the clubs in its grade.

**Photographer**:
The free-text name of whoever took an entry's image, typed by the club. Results show it with the club's name, as "Photographer — Club", on the results page, the top three and the club's results email; the Results screen gives them separate Photographer and Club columns. Judges never see it. A results page with names hidden leaves both out. Names that differ only in case or surrounding spaces are the same photographer. An admin can correct or clear a photographer's name on the Submissions screen at any time, even after the results are recorded, since the results read it from the entry. It isn't held to the photographer limit then. A photographer can't be found by a data request made with an email address: a club's data export lists its entries' photographers, and deleting the club or the entry removes them.
_Avoid_: Author (the rules' word), member (the club is the member)

**Entry status**:
Whether an entry competes. An entered entry is voted on, judged and ranked. A substitute waits to replace a disqualified entry in its panel. A disqualified entry is out of the competition: it leaves the ballot and the results, and its votes stay but no longer count, but the club still sees it. An admin changes an entry's status on the Submissions screen. They can disqualify an entry, in any competition, until its results are recorded. Promoting a substitute, bringing back a disqualified entry or making an entry a substitute puts it on the ballot or beside it, so it's allowed only before the category's voting starts and while it has no votes, and only within the panel's rules or the category's quota. Every entry from before interclub competitions is entered. Disqualifying a whole club is the organiser's decision, not the plugin's.

**Original**:
The full-size file a member uploaded for an entry, kept in the media library for export until an admin discards it. Discarding originals leaves the entries in place. WordPress also keeps a 2560px `-scaled` copy of a larger original as its attached file; that copy isn't the original, and export uses the full-size file. Originals are private media: only people who can read the site's private media, such as administrators and editors, see them in the media library. The address of a file still opens for anyone who has it.

**Finalised entries**:
A competition whose entries an admin has fixed after uploads closed and before any voting, on its Finalise entries page. Finalising saves each category's run: which entries are judged, and the position each one is shown at. That's the order of the ballot, the slideshow and the printed run order, so prints can be sorted and numbered to match. Once finalised, no entry can be added, moved between categories or made a substitute, entry numbers can't be regenerated, and uploads can't reopen. An entry disqualified or removed afterwards leaves a gap, so the other positions and image numbers stay as printed; a substitute promoted afterwards goes last, and an entry brought back keeps its old position. Finalising is optional, and an admin can undo it until any voting starts. Resetting doesn't undo it.
_Avoid_: Run order (that's the list finalising saves), locking

**Competition phase**:
Where a competition is in its life: Scheduled, Accepting uploads, Uploads closed, Results published, Closed or Archived. It's Closed from its close date. A close date must come after the open date, or the competition would never be open, so saving one on or before it is refused; a competition may have no close date. The edit form has only the day, so setting an open competition's close date to today or earlier closes it when the form is saved, and saving the form with the day unchanged keeps the time it closed.
_Avoid_: Status, state

### Voting

**Voting stage**:
How far one category has got on competition night: Not started, Previewed, Voting, Slideshow shown, Critique or Done. A competition has one voting stage per category. Votes are accepted at Voting and Slideshow shown. Only one competition in the club accepts votes at a time, and within it only one category, unless the competition takes **several categories at once**. Once a category's voting has started (any stage past Previewed), its entries are fixed: none can be added, moved in or out, or removed, and uploads can't reopen, until the category is reset. Before voting starts, entries can be fixed earlier by finalising them (see **Finalised entries**).
_Avoid_: Step

**Several categories at once**:
A competition setting, off by default and copied from its type, that lets more than one of its categories accept votes at the same time. Members vote from home over several days, so a category opens straight from Not started, with no preview. Voting Controls runs it as one list of steps for the whole competition: open voting in every category with entries not yet voted on, close voting in all of them, then critique each category in any order. Categories accepting votes or finished are left as they are. Members are told once: the "voting opened" email goes out only when a category opens while none of the competition's others is accepting votes, and an emailed-links send gives each member one email with a link for each open category. It can't change once any category's voting has started. Several competitions still never accept votes at once.

**Ballot**:
One voter's scores for every entry in one category of a competition, their own entries included. A voter casts at most one ballot per category, and it is kept whole or not at all. A judge's ballot scores every entry in the open category, from the competition's score list.
_Avoid_: Votes (for the set), submission

**Draft ballot**:
A judge's scores and written critiques for a category, saved as they work and not yet submitted. It counts for nothing and only the judge sees what's in it; admins see how many images are scored. In live judging the draft holds the scores as they're given: the room sees each image's total, and closing voting makes the drafts ballots.
_Avoid_: Partial ballot, unsubmitted votes

**Written critique**:
What a judge writes about one image while scoring it, when the competition's **Judges write critiques** setting is on. Optional for each image. The entrant reads it once results are published, and the room sees it in the Critique slideshow, never with the judge's name. An admin can edit or remove it.
_Avoid_: Critique (alone; that's the stage), comment, feedback

**Live judging**:
Scoring in front of an audience, when a judged competition's **Judges score live** setting is on. One category is judged at a time, and the slideshow leads: each judge's link shows the image on screen, and the slideshow waits until every judge has scored it, then shows its total score. A judge can change their score while that image is on screen. The room sees which judges have scored, by number, never their scores or whose image it is. Closing voting makes the scores final.
_Avoid_: Live voting, live scoring

**Voting gallery**:
The voting page for voters who go through a category's images at their own pace: judges unless they score live, and members when the competition takes several categories at once. They score from the thumbnails or open an image full screen and move to the previous or next one in the same category; both fill in the one ballot. Members voting one category at a time, with the slideshow, get the thumbnails alone, and "Click image to zoom" decides whether those open the full image in a new tab.
_Avoid_: Gallery (alone), slideshow, lightbox

**Vote**:
The score one entry got on one ballot.

**Voter**:
Whoever casts a ballot. A link voter is a member, proved by their voting link. A judge is proved by their judge link. A named voter is a name given with the club's voting password, taken on trust. Names that differ only in case, accents or surrounding spaces belong to the same voter, so "Seán" and "sean" are one voter.
Exports and deletions match password votes by the member's current name alone. They miss votes under other names and can't tell people with the same name apart. We accept this because renaming votes or matching earlier names could attribute someone else's votes to the member. Emailed voting links identify the member directly.
Asking for a voting link replaces the member's earlier one. That's an accepted trade-off: anyone who knows a member's email can make their earlier link stop working, at most once every 5 minutes, but the member always receives the newest link, so no votes are lost.
_Avoid_: User, member (for a named voter)

**Voting link**:
A member's private link to vote in one category of a competition whose members vote with emailed links. A member can ask on the voting page, and is sent one email with a link for each open category they haven't voted in. Once categories open an admin emails every member who may enter and hasn't voted there yet, again one email with a link for each open category whose links haven't been sent. An admin can also email one to a single member who says theirs never arrived. Any new link for a member replaces their earlier one for that category.
_Avoid_: Magic link, token (for the link)

**Voting password**:
The competition's shared password. When members vote with the password, it is what lets a named voter in. When they vote with emailed links, a voting password is a second check that the voter is in the room, where it's shown: a link voter needs both their link and the password, once per competition. A blank password means no check. Judges never need it.
_Avoid_: Room password, PIN

**Judge**:
Someone outside the club who scores a judged competition. The club keeps one list of judges, a name and an email, apart from its members. An admin chooses the judges for each competition, and each gets a private link that works only while they are chosen for it and a category is open. In the competition each has a number, in the order they were added, which stays theirs whoever else comes or goes. A judge scores every entry in the open category once. Deleting a judge keeps the scores they submitted, without anything that identifies them, and deletes their draft ballots. A privacy erasure request covers judges.
_Avoid_: Adjudicator, voter (for a judge)

**Judged competition**:
A competition whose "Who scores" setting is Judges rather than the voting password or members' voting links. Only its judges score it: members get no voting links, the password doesn't work, they aren't sent "voting opened", and upload emails don't mention voting. Total score is the sum of the judges' scores. Public results pages and the results email show only the total and position; admins can still see individual scores. Judges go through the images at their own pace, unless they score live (see **Live judging**), so a category opens for voting from Not started as well as from Previewed. An admin can still play the preview, which doesn't move the category on.

**Reset**:
Returning a category's voting stage to Not started, optionally clearing its votes, and judges' draft ballots with them. It lifts the rule that fixes a started category's entries (see **Voting stage**). Votes it keeps still stop entries being added to the category or moved in or out. It keeps finalised entries finalised, along with their run positions.

**Self-vote**:
A member's vote on their own entry. Members vote on their own entries like any others, and are expected to give them the top score. It doesn't apply to judges, who aren't members and have no entries.

### Results

**Total score**:
The sum of an entry's votes. An entry with no votes has a total score of 0. It's worked out from the current votes until it's recorded, when results are published or, if they never were, when the competition closes.
_Avoid_: Score (alone), points

**Score slideshow**:
The slideshow an organiser plays from Voting Controls once every category is done, to announce results in the room: every image with its total score, category by category and grade by grade, in run order, over and over until it's stopped. It never shows positions or a judge's scores. Its scores are refused until voting has closed in every category with entries. In an interclub competition it names each image's club, never the photographer. In any other competition it names nobody.
_Avoid_: Results slideshow

**Ungraded entry**:
An entry whose member has no grade from the club's list, or no longer exists. It is a data error: only admins see it, so they can fix it, and it has no position in anything members see. In recorded results, an entry whose member was deleted after recording isn't ungraded: it's a former member's.

**Position**:
An entry's place within its category and grade, ordered by total score. Tied entries share a position, and the next score takes the next position (1, 1, 2), so no position is skipped. Recorded with the total score.
_Avoid_: Rank, place

**Award**:
One of the names on a competition's list of awards, each given by the judges to one image in each category and grade, once they've scored. The club writes the list, up to 10 names of its own choosing, on the competition type; a new competition copies it and can change its own. Until it does, the list is Gold, Silver, Bronze, Honourable Mention 1 and Honourable Mention 2. No award ranks above another: the order is only the order they're shown in. Two awards can share a name and are still different awards, and a renamed award is still the same one. Once any has been given, and for good once they're locked, awards can be renamed and reordered but not added or removed. A competition gives awards only when its **Give awards** setting, off by default and copied from its type, is on. The judges decide them and don't have to follow the scores; the organiser enters their picks on the Awards page, which shows no names, as the judges see it. They pick from the **shortlist**: every image at each total score, highest first, until there is at least one for each award, so a tie is never split. An image holds one award at most, so giving it one that another image has swaps the two, or moves the award when it had none. If correcting a member's grade leaves two images in a grade with the same award, it counts as not given until the organiser gives it again. Results can't be published until each category and grade has all its awards, or one per image when it has fewer images than awards. Publishing locks the awards: hiding the results, or resetting the competition, doesn't unlock them. If a member's grade is corrected after that, the awards of the grade their image left and the one it joined can change again, and no others; publishing again needs those grades complete. Before then, resetting that clears votes clears the awards picked from them. An ungraded entry gets no award. The results page shows an image's award beside its score while results are published. Opened from the share link before then, it shows scores but no awards.
_Avoid_: Prize, place, position (that follows the scores)

**Recorded results**:
Each entry's total score, vote count, grade and position, kept when results are published, or the first time they're needed once the competition has closed. Every results page, the Results screen, the export and the results email read them from then on, so deleting a member, removing an entry or changing a grade afterwards moves nobody. A recorded entry keeps the grade it was entered in. Publishing again replaces them until the competition closes; after that, results can't be hidden and publishing keeps them. A record made before the competition closes or is archived counts only while results are published. If they're hidden when it closes or is archived, the next time they're needed they're recorded afresh from the entries and votes as they are then. To correct them after the competition has closed, move its close date into the future, then hide and publish the results again. A member recorded in the wrong grade, such as one moved up a grade before the 0.4.0 upgrade recorded every earlier competition, is put back in the grade they entered in from the closed competition's Results screen: all their entries in it move, and its categories are ranked again from the recorded scores. Once the close date is moved into the future, the results are recorded again, by publishing them or, if they're hidden when it closes again, the next time they're needed. That records every member in their grade today, which undoes any correction.
_Avoid_: Snapshot, frozen results

**Public results**:
The club's one choice of who sees published results: private, public, or public with past competitions. While private, the results page and the top three page show a competition's results, the latest one's included, only with that competition's results share link, which members get in the results email, and without it they say the results aren't public; there are no past competitions either, since they show published results. Public shows them to anyone, and the third choice adds the past competitions page. A new install starts private. A club upgrading to 0.6.0 with competitions, or with past competitions on, kept its results public, and every competition without a share link got one. It doesn't change a member's page.

**Former member**:
How recorded results show an entry whose member has since been deleted, for whatever reason. No name is kept, the image went with the entry, and the entry keeps its position. Votes matched to a deleted member still count, and a ballot cast under their current name shows as "Former member #" and the number their record had.

### Email

**Email template**:
The subject and body one kind of email is sent with, with merge tags filled in for each member. Every kind has a default template, and an admin's edited template replaces it until they restore the default. What the Email Templates screen shows is what members get.

**Requested email**:
An email sent because a member or an admin asked for it: an upload link, a voting link, or the results. It always sends.

**Organiser email**:
The club's one address for emails meant for whoever runs its competitions rather than its members, such as a new registration. When it's blank they go to the address the club's emails are sent from.
_Avoid_: Admin email (that's WordPress's own, for whoever runs the site)

**Notification**:
An email sent automatically when something happens, such as voting opening in a category or a member's upload being saved. A club can switch each kind of notification off.
_Avoid_: Alert

**Announcement**:
An email telling members about a competition that hasn't opened yet. An admin sends it from the Send newsletter page, in the Competitions menu, to the active members of the competition's type who haven't stopped announcements and aren't its entrants. Sending it again for the same competition needs confirming. Unlike requested emails and notifications, a member can stop announcements: from the unsubscribe link in one, or with "Emails about future competitions" on their member page. An admin sees on the Members screen who has stopped them, and can stop or start them from the member's edit form when the member asks. The registration page says they may get announcements, with an unticked box to opt out. A tick counts only once they finish signing up, and leaving it unticked never starts announcements again for a member who stopped them. Stopping announcements never stops any other email, so upload links, voting links, results and notifications still arrive. Deactivated members don't get announcements. To members they're "emails about future competitions"; to admins they're "newsletter emails".
_Avoid_: Reminder

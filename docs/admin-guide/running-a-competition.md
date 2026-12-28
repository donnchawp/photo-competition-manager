# Running a competition

This page walks through a monthly competition from start to finish: creating it, getting images in, closing uploads, fixing the run order, running each category on competition night from **Voting Controls**, publishing the results, and closing and archiving it afterwards. It assumes your pages, grades, members and competition type are already set up (see [Getting started](getting-started.md)). What happens to the results once they're out is on [Results](results.md).

Only one competition runs at a time. The upload page, the voting page and **Voting Controls** all work on the competition that is open now: the one whose open date has come and whose close date hasn't. On the **Competitions** list, it has a green **Open** label next to its title.

## The life of a competition

A competition moves through these phases on its own or when you press a button:

| Phase | How it gets there | What members can do |
|---|---|---|
| Scheduled | Its open date is still to come | Nothing yet. The upload page says "No active competition is currently accepting uploads." |
| Accepting uploads | The open date arrives | Upload, change and delete their images |
| Uploads closed | You press **Close Uploads** | Vote, when you open a category |
| Results published | You press **Publish Results** | See results (see [Who sees the results](results.md#who-sees-the-results)) |
| Closed | The close date arrives, or you press **Close Competition** | Nothing changes from here: results are recorded for good |
| Archived | You press **Archive** | The competition disappears from every public page and from the Results screen |

Uploads don't close by themselves on a date. They stay open until you press **Close Uploads**, or until the competition closes. The close date ends everything: uploads, voting and the right to hide results. Set it to the day after competition night, not the upload deadline.

## Create a competition

1. Go to **Competitions**.
2. Under **Create Competition**, fill in:
   - **Title**. Add `{grade}` to show each entrant their own grade's name, for example "{grade} 2026".
   - **Slug (optional)**. Leave it blank to make one from the title. It's the last part of the competition's address on the past competitions page, and no two competitions can share one.
   - **Type**, if your club has more than one competition type.
   - **Open Date** and **Close Date**.
3. Click **Create Competition**.

The competition takes a copy of its type's categories and settings. Change them for this competition only on its **Settings** tab (click **Edit**, then **Settings**). See [Competition types](competition-types.md) for every setting.

| Setting | What it does | When it locks |
|---|---|---|
| **Title** | The name members see. `{grade}` becomes the entrant's own grade name | Never |
| **Slug** | The competition's address on the past competitions page | Never, but changing it changes that address |
| **Type** | Which categories, settings and members the competition has | Once it has entries |
| **Open Date** | Uploads open at the start of this day | Never |
| **Close Date** | The competition closes at the start of this day | Never. Setting it to today or earlier closes the competition when you save |

### Dates

- Only one competition can be open at a time. If the dates you enter overlap another competition, you get "These dates overlap ..., and only one competition can be open at a time. Change its dates or close it first." with a link to the other competition.
- Only the part from now on is checked, so competitions that overlapped in the past don't block each other.
- The close date must come after the open date. A close date on or before the open date, the same day included, is refused with "The close date must be after the open date." The form keeps what you typed so you can fix the date.
- A blank open date means the competition is open straight away. A blank close date means it never closes, so it overlaps every competition after it.
- Dates are whole days. The competition opens and closes at midnight UTC at the start of the day you pick (1am in Irish summer time).

## Get the upload links out

Members upload through their own upload link. How they get it depends on the competition:

- **Open to everyone in the type**: nothing is sent automatically. When uploads are open, go to **Competitions**, hover over the competition and click **Send Upload Emails**. Every member who may enter gets their link. The link is greyed out until the competition is open.
- **Selected entrants that take registrations**: when the open date arrives, every entrant who hasn't had an upload link is emailed one, once. Reopening uploads or moving the open date afterwards sends nothing more. You can still use **Send Upload Emails** for everyone.
- **One entrant whose link went missing**: send it from the competition's **Entrants** tab, or the member can ask for one by typing their email address on the upload page.

The page shows progress while the emails go out. Keep it open until it says they've been sent. See [Emails](emails.md) for how sending works.

## Watch the entries come in on the Submissions screen

Go to **Competitions → Submissions**. It opens on the current competition. Choose another competition, or one member, from the drop-downs and click **Filter**.

The table lists every entry with its **Member**, **Category**, **Image**, **Filename**, **Random #** (the number voters see), **Total Score**, **Votes**, **Status** and when it was **Submitted**. Under it, **Submission Status** shows each member's count against the quota in each category (grey for none, yellow for some, green for full) and whether they've opened their upload link and voting link.

From this screen you can:

- **Upload Image for Member**: choose the member and category, pick a JPEG and click **Upload Image**. This ignores the competition's dates and status, so you can add a late entry after uploads close. It can't add to a category that has started voting or has votes, or to a competition whose entries are finalised.
- **View/Edit Uploads**: opens a member's upload page as them. It still works after uploads close, so you can manage their entries.
- **Disqualify** an entry, or **Reinstate** one. See [Good to know](#good-to-know) for when.
- **Delete Selected**: tick entries and delete them, with their votes and files.
- **Regenerate Random Numbers**: shuffle the numbers voters see. Not allowed once voting has started or entries are finalised.
- **Delete Original Images**: see [Exports](results.md#exports).

Interclub competitions add photographers, panels and substitutes here. See [Interclub competitions](interclub.md).

## Close uploads

Do this once the upload deadline has passed, before competition night.

1. Go to **Competitions → Voting Controls**, or to **Competitions**.
2. Click **Close Uploads**. On Voting Controls it's in the bar at the top, beside **Uploads**.

Members can no longer upload, change or delete images. Registration closes too. Voting can't start until uploads are closed.

To reopen, click **Reopen** on Voting Controls or **Open Uploads** on the Competitions list. It's refused, with the reason on hover, while results are published, while entries are finalised, while any category is open for voting or has started, or once any votes exist.

## Finalise entries (optional)

Finalising fixes which entries are judged and the order they're shown in. Do it if you sort and number prints, or if the competition leaves unpaid entrants out of judging (then it's required before voting can start).

1. Go to **Competitions → Finalise Entries**, or click **Finalise Entries** in the steps at the top of Voting Controls (see [The competition's steps](#the-competitions-steps)).
2. Check the **Entrants** table. If the competition has an entry fee, mark each entrant **Paid** or **Unpaid** here.
3. Read the line that says how many entries from how many entrants will be finalised, and who is left out as unpaid.
4. Click **Finalise entries**.
5. Print the page. The **Run order** shows each category's entries by **Position**, with **Image #**, a thumbnail and who it's **By**. Each category starts a new printed page. Use the **Category** drop-down and **Show** to print one category.

The run order is the order of the ballot and the slideshow. Before you finalise, the page shows it marked "Not final".

Once entries are finalised:

- No entry can be added, moved between categories or made a substitute.
- Uploads can't reopen and random numbers can't be regenerated.
- An entry disqualified or removed later leaves a gap; nothing is renumbered, so numbers written on prints stay right.
- A substitute promoted later goes at the end.

To undo, click **Undo finalising** on the same page. This works only until any voting starts. Run positions are then worked out afresh, so check numbers already written on prints.

## Competition night: Voting Controls

Go to **Competitions → Voting Controls**. The page shows the current competition only. At the top:

- The competition's steps, with what to do next (see [The competition's steps](#the-competitions-steps)).
- A bar with the competition's title, **Uploads** (Open or Closed) and **Results** (Visible or Hidden, with **Hide** while visible).
- Once entries are finalised, a line saying "Entries are finalised." with a **Run order** link.
- Warnings, if any: members with entries but no grade (the page stops there until you fix them on [Members](members.md)), missing voting or results pages, unpaid entrants, or voting open in another competition.
- **Quick Actions**, which opens to **Show QR Code** (the voting page address as a QR code, with the **Voting Password:** above it when members need one), **Full Results** and **Top 3 Results**. The results buttons carry the share link, so they show the scores so far even before results are published.

Below that is one tab for each category that has entries, with its image count. A tick marks a finished category, and a dot marks one open for voting. Categories with no entries don't appear.

Each category runs through its own list of steps. The step you're on is highlighted with its buttons; finished steps are crossed out.

![Voting Controls with voting open in one category of a judged competition](images/voting-controls-steps.png)

### The competition's steps

The row at the very top of Voting Controls shows the whole competition as seven steps: **Create**, **Send upload emails**, **Close uploads**, **Finalise**, **Voting**, **Publish results** and **Close**. Finished steps have a tick and the step you're on is highlighted. Under each step's name a grey line says where it stands, for example "Sent 3 March 2026", "22 entries from 11 members" or "1 of 2 categories done".

- **Send upload emails** counts as done once any upload link has been emailed, whether from the Competitions list, the **Entrants** tab or when the competition opened. It also counts as done once uploads close, even if no emails went out.
- **Finalise** has a dashed circle while it's optional. Once voting starts without it, it shows **Skipped**. It's a required step, not optional, when the competition leaves unpaid entrants out of judging.
- **Voting** is done once every category with entries has its voting closed. A category doesn't need its critique to count. Publishing the results also counts the Voting step as done.

Under the row, **Next:** says what to do now, with a button that does it:

| Step | The button |
|---|---|
| Send upload emails | **Send Upload Emails** |
| Close uploads | **Close Uploads** |
| Finalise (only when it's required) | **Finalise Entries** |
| Voting | None: use the category steps right below. While finalising is still optional, a **Finalise Entries** button sits beside the sentence. |
| Publish results | **Publish Results**. If the competition gives awards, the sentence reminds you to give every award on the **Awards** page first. |
| Close | None. The sentence gives the close date, or, with no close date, says to close the competition from the **Competitions** page. |

If no category has any entries, the Voting step says there's nothing to vote on and has no button.

**Hide**, at the corner of the row, hides the guide for you only; other admins still see it. The row folds into one line, such as "Step 5 of 7: Voting", which keeps the step's button, if it has one, and **Finalise Entries** while finalising is optional. The line on the plugin's other pages disappears too (see [Where things are](README.md#where-things-are)). Click **Show** on Voting Controls to bring both back.

### Run a category (members vote one category at a time)

This is the routine when members vote in the room, with the password or emailed links, and **Let several categories take votes at once** is off.

1. **Preview Slideshow**. Click **Start Preview ▶** to show the images to the room. Set **Duration:** in seconds per image first; 0 means you press Space to move on. When it ends, or if you skip it, click **Continue →**. You must click **Continue →** to reach the next step, even if you don't play the preview.
2. **Open Voting**. Click **Open Voting**. The category starts taking votes and its tab gets a dot. If the button is greyed out, the reason is beside it (for example, another category is still open).
3. **Show Slideshow**. Click **Start Slideshow ▶** to show the images on the projector while members vote on their phones. Click **Continue →** when you're ready to close voting.
4. **Close Voting**. Click **Close Voting**. Votes for the category are locked in.
5. **Critique**. Click **Start Critique ▶** for a slideshow to discuss each image. Its duration defaults to 0, so you move on with Space or the arrow keys. When you're done, click **Continue →**. The category is finished.

Then click the button under the finished steps, such as **Go to Mono**, or the next category's tab, and do the same. Only one category takes votes at a time, so close one before you open the next.

During any slideshow: Space pauses and resumes (or moves on when the duration is 0), the arrow keys move back and forward, Escape stops it. **Pause**, **Resume** and **Stop Slideshow** buttons are on screen too. Stopping a slideshow doesn't move the category on; only **Continue →** does.

The durations start from the competition's **Preview Duration**, **Voting Slideshow Duration** and **Critique Duration** settings. Changing them on Voting Controls lasts only for that slideshow.

### What's different for judged competitions

When **Who scores** is **Judges**, judges score on their own links at their own pace. There's no Preview step: **Play Preview (optional)** sits beside **Open Voting** instead, and playing it doesn't move the category on. A **Judges** panel lists each judge as Scored or with how many images their draft has scored. Check every judge has scored before you click **Close Voting**: a draft doesn't count until the judge submits it. Reload the page to update the list.

When judges score live, the steps are **Open Voting**, **Judge Live** and **Critique**. See [Judges](judges.md).

### Several categories at once

When **Let several categories take votes at once** is on, members vote from home over several days. There are no tabs, and the whole competition runs as one list:

1. **Open Voting**: opens every category with entries that hasn't been voted on yet. Categories without entries are listed as "No entries, so left out".
2. **Close Voting**: closes every category taking votes. Each category is listed, with a dot while it's open.
3. **Critique**: each category has **Start Critique ▶** and **Done**. Do them in any order. **Done** finishes a category without playing its critique.

Members are told once: the "voting opened" email goes out only when no other category of the competition was already taking votes.

### Voting links and the password

How members get in depends on **Who scores**:

- **Members, with the voting password**: when you open a category, members of the type are emailed that voting is open (if the "Voting opened" notification is switched on, and a voting page is set and published). Show the password and QR code from **Quick Actions**.
- **Members, with emailed links**: once a category is open, a **Voting links** panel appears. Click **Email voting links** to send every member who may vote their own link for each open category, in one email. You can do this once per category; sending again would stop the links of members part-way through voting. The panel then says when each category's links were sent. To help one member whose link didn't arrive, pick them under **Send new links to one member whose links didn't arrive** and click **Send links**. If a voting password is set, they need it too, as a check they're in the room.
- **Judges**: members get no voting email. See [Judges](judges.md).

### Reset a category

Use this when something went wrong, for example voting was opened in the wrong category.

1. On the category's tab, click **Reset** (it appears once the category has moved on, or has votes).
2. Tick **Also clear all votes for this category** if you want the votes gone.
3. Click **Reset**, or **Cancel**.

With several categories at once, **Reset** covers every category, with **Also clear all votes**.

What reset does:

| | Reset, keeping votes | Reset, clearing votes |
|---|---|---|
| Category goes back to step 1 | Yes | Yes |
| Votes | Kept. Entries with votes still can't move in or out of the category | Deleted |
| Judges' draft ballots | Kept | Deleted |
| Voting links | Kept | Deleted, and you can email them again |
| Awards picked from the scores | Kept | Cleared, unless results were published |
| Finalised entries and run positions | Kept | Kept |
| Published results | Stay published | Stay published |

The **Reset Voting** link on the Competitions list resets every category of any competition, including closed, archived and finished ones. It opens a page where you type the competition's name to confirm. **Keep the votes** is ticked; untick it to clear them as well, as in the right-hand column above. If every category is still at step 1 and there are no votes, the page only says there's nothing to reset.

```mermaid
stateDiagram-v2
    [*] --> NotStarted
    NotStarted --> Previewed: Continue after Preview (members, one category at a time)
    NotStarted --> Voting: Open Voting (judged, or several categories at once)
    Previewed --> Voting: Open Voting
    Voting --> SlideshowShown: Continue after Show Slideshow
    Voting --> Critique: Close Voting (several at once, or judged live)
    SlideshowShown --> Critique: Close Voting
    Critique --> Done: Continue, or Done
    Done --> [*]
    Previewed --> NotStarted: Reset
    Voting --> NotStarted: Reset
    SlideshowShown --> NotStarted: Reset
    Critique --> NotStarted: Reset
    Done --> NotStarted: Reset

    NotStarted: Not started
    SlideshowShown: Slideshow shown
    note right of Voting
        Votes are accepted at
        Voting and Slideshow shown
    end note
```

## All categories complete

When every category is finished, the steps are replaced by **All Categories Complete**.

![The All Categories Complete panel](images/voting-controls-complete.png)

- **Show scores** plays every category's images with their total score, grade by grade in run order, over and over until you press Escape. It never shows positions or a judge's own scores. In an interclub competition it names each image's club; otherwise it names nobody. Set **Slideshow duration:** first.
- Each category has **Slideshow** and **Critique** buttons to play them again, using **Slideshow duration:** and **Critique duration:**.
- **Publish Results** publishes the results. It's there until you've published.
- **View Full Results** and **View Top 3 Results** open the results pages with the share link.

## Give awards

Only if the competition's **Give awards** setting is on. After scoring, the judges choose an image for each award in each category and grade, and you enter their picks.

1. Go to **Competitions → Awards**. The menu item is there only when a competition gives awards.
2. Choose the competition, then a category and grade button. A button goes green once it has all its awards.
3. Click an award under an image to give it, and click it again to take it away. Images without an award have a red line around them. With an image selected, the number keys give awards too: 1 for the first award, 0 for the tenth.
4. Changes save straight away.

The page shows the shortlist only: every image at each total score, highest first, until there's at least one for each award, so a tie is never split. It shows no names. Giving an award another image holds swaps the two.

You can't publish results until every category and grade has all its awards, or one per image where it has fewer images than awards. Publishing locks the awards.

## Publish the results

1. Close voting in every category and finish each one (step 5 done).
2. Give every award, if the competition gives awards.
3. On Voting Controls, under **All Categories Complete**, click **Publish Results**.

The message says "Results are now visible to the public." or, while your club keeps results private, "Results are published. Members can see them with the results share link." Publishing records each entry's total score and position. See [Results](results.md) for what that means and how to email members.

To take the results down, click **Hide** beside **Results** on Voting Controls. You can't hide them once the competition has closed. You can't start voting again while results are published.

A competition that reached its close date without being published is published from the **Results** screen instead, since Voting Controls only shows the current competition. See [Publish a closed competition's results](results.md#publish-a-closed-competitions-results).

## Close the competition

The competition closes by itself at the start of its close date. To close it early:

1. Go to **Competitions**.
2. Hover over the competition and click **Close Competition**.
3. Confirm. The close date is set to now and any category still taking votes is closed.

You can change the close date again from **Edit**. Once closed, results are recorded for good: they can't be hidden, and publishing again keeps them as they are. To correct them, see [Recorded results](results.md#recorded-results).

## Archive a competition

Archiving tidies away a competition you no longer want anywhere public.

1. Go to **Competitions**.
2. Hover over the competition and click **Archive**.

It moves to the **Archived** view. To bring it back, open **Archived** and click **Restore**; this is refused if its dates now overlap another competition. An archived competition can't be edited until you restore it.

The **Active** and **Archived** views each list 10 competitions at a time, the most recently created first. Use **Next** and **Last** under the list to reach older ones.

**Delete** removes a competition for good, with all its images, votes and tokens. It opens a page where you type the competition's name to confirm. Capitals and extra spaces don't matter.

## What each public page shows

| Stage | Upload page | Voting page | Results and top three pages | Past competitions |
|---|---|---|---|---|
| Before the open date | "No active competition is currently accepting uploads." | "No active competition found." | The last competition with published results | Earlier published competitions |
| Uploads open | Upload form for members with a link | "Voting is not currently open for any category." | As above | As above |
| Uploads closed, no category open | "This competition is not currently open for submissions." | As above, with **Check If Voting Is Open** | As above | As above |
| A category open for voting | As above | The ballot for each open category | As above | As above |
| Results published | As above | No category open | This competition's results, if your club's results are public; otherwise "These results aren't public. Members get a link to them by email." | This competition joins the list, if your club shows past competitions |
| Closed | "No active competition is currently accepting uploads." | "No active competition found." | Unchanged | Unchanged |
| Archived | As for closed | As for closed | Never shows it. Its share link shows the default competition instead | Gone |

The results share link shows a competition's results at any stage, including scores while voting is still open. Members get it in the results email.

## Good to know

- The close date closes everything, so set it after competition night. Uploads don't close on a date: press **Close Uploads**.
- Voting Controls works only on the competition open by its dates. After the close date it says "No open competitions found", even if you didn't finish. Move the close date into the future to finish voting.
- You can't open voting until uploads are closed and results are hidden.
- With members voting one category at a time, **Open Voting** stays out of reach until you click **Continue →** on the Preview step, whether or not you played the preview.
- **Show Slideshow** has no Close Voting button. Click **Continue →** to reach **Close Voting**.
- Once a category's voting has started, its entries are fixed: none can be added, moved in or out, or removed, and uploads can't reopen, until you reset it.
- You can disqualify an entry until its results are recorded. Once its category has votes, it can't be brought back without clearing them.
- Resetting never undoes finalising, never hides published results and never brings back awards that publishing locked.
- **Reset Voting** on the Competitions list works on any competition; the **Reset** on Voting Controls only on the one open now. Both let you keep the votes.
- Only one competition takes votes at a time. If Voting Controls says voting is open in another competition, close that competition first.
- **Generate Results Link** on the Competitions list makes a new share link and stops the old one working, including in emails already sent.
- Archived competitions drop off the **Results** screen. Export what you need first (see [Exports](results.md#exports)).

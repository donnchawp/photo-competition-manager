# Results

This page covers everything that happens to scores once they're in: the **Results** screen in wp-admin, how results get recorded and fixed, who can see them on the public pages, the past competitions page, what members see on their own page, how ties work, and the exports. Publishing a running competition's results happens on Voting Controls and is covered in [Running a competition](running-a-competition.md#publish-the-results).

## How a total score and position are worked out

- An entry's **total score** is the sum of its votes. An entry with no votes scores 0.
- Entries are ranked within their category and grade, highest total first. Members only compete against others in the same grade.
- Tied entries share a position, and the next score takes the next position: 1, 1, 2. No position is skipped, and nothing breaks a tie.
- Disqualified entries, substitutes and entries left out at finalising have no position.
- In a judged competition the total is the sum of the judges' scores. Public pages show only the total and position; you can still see each judge's score on the Results screen.

## The Results screen

Go to **Competitions → Results**. The page is headed **Results Dashboard** and opens on the current competition, or the one that opened most recently.

![The Results Dashboard for a competition with published results](images/results-dashboard.png)

From top to bottom:

1. **Competition:** choose a competition. Archived competitions aren't listed.
2. A **Publish Results** notice, only for a competition that closed without its results being published (see [below](#publish-a-closed-competitions-results)).
3. Four cards: **Total Images**, **Total Votes**, **Participants** and **Avg Score**.
4. A warning if any entries are **Ungraded**: their member has no grade from the club's list, or no longer exists. These entries aren't ranked with any grade and their members get no position in the results email. Fix the grade on [Members](members.md).
5. **Club results**, in an interclub competition only. See [Interclub competitions](interclub.md).
6. A tab for each category, with its image count.
7. **Category Statistics** for the chosen category: **Images**, **Votes**, **Avg Score**, **Range** and **Participation**.
8. One table per grade, with **Rank**, **Image**, **Member** (in interclub: **Photographer** and **Club**), **Score**, **Votes** and **View Details**.
9. **Grades in this competition**, for a closed competition only (see [Correct a member's grade](#correct-a-members-grade-in-a-closed-competition)).
10. **Export Results (CSV)** and **Email Results**.
11. **Share Results**: the competition's share link, and **Send to Committee** and **Send to All Members**.

Before results are recorded, the screen works from the votes as they are now, so you can watch scores come in while voting is open.

A member deleted after the results were recorded shows as *Former member*. An entry whose member is missing before recording shows as *Unknown*; that's a data error.

### Image details

Click **View Details** beside an entry. The **Image Details** page shows:

- The image, with **Member:**, **Email:**, **Grade:**, **Category:** and **Image #:**.
- **Statistics**: **Total Votes**, **Average Score**, **Median Score**, **Min Score**, **Max Score** and **Std Deviation**.
- **Individual Votes**: each **Voter**, their **Score** and the **Timestamp**. Judges and members are named. A password voter shows the name they typed. A deleted member's vote shows as "Former member #" and a number.
- **Critiques**, when judges wrote any.

Click **← Back to Results** to return.

### Edit or remove a judge's critique

Judges' written critiques appear on the image's details page under **Critiques**, each with the judge's name. The entrant reads them once results are published, without the judge's name.

1. On the Results screen, click **View Details** beside the image.
2. Under **Critiques**, change the text in the box and click **Save**, or click **Remove** and confirm.

Good to know:

- The entrant isn't told when you edit or remove a critique.
- The original text isn't kept. An edited critique shows "Edited" and the date.
- Emptying the box and saving removes the critique.
- A critique can be up to 1,000 characters. If your edit is longer, the page keeps what you typed so you can shorten it.

## Recorded results

When results are published, each entry's total score, vote count, grade and position are recorded. From then on every results page, the Results screen, the CSV export and the results email read the recorded results, so later changes don't move anyone:

- Deleting a member: their entries keep their position, shown as *Former member*.
- Removing an entry after recording: it stays in the recorded results, without its image.
- Changing a member's grade: the recorded entry keeps the grade it was entered in.

When results are recorded depends on the competition's state:

| State | What happens |
|---|---|
| Results never published, competition still open | Nothing is recorded. Pages work from the current votes |
| You publish while the competition is open | Results are recorded. Hiding and publishing again records them afresh from the votes as they are then |
| The competition closes with results published | The record is fixed. Results can't be hidden, and publishing again keeps it |
| The competition closes without results published | Results are recorded the first time anything needs them |
| The competition closes or is archived while results are hidden | The earlier record is set aside, and they're recorded afresh from the entries and votes as they are then |

### Correct results after the competition has closed

1. Go to **Competitions**, click **Edit** on the competition, and move its **Close Date** into the future. Click **Update Competition**.
2. On Voting Controls, click **Hide** beside **Results**.
3. Make your correction (for example, reset a category, or fix an entry).
4. Publish the results again.
5. Set the close date back.

Publishing again records every member in the grade they're in today, which undoes any grade correction made on the closed competition.

### Publish a closed competition's results

A competition that reached its close date without results being published doesn't show on the results pages or the past competitions page. Voting Controls no longer shows it, so publish it from the Results screen:

1. Go to **Competitions → Results** and choose the competition.
2. In the notice at the top, click **Publish Results** and confirm.

This also closes uploads, if nobody pressed **Close Uploads**. Once published this way, the results can't be hidden again. The same checks apply as on Voting Controls: no category can be taking votes, and every award must be given.

### Correct a member's grade in a closed competition

Use this when a member was recorded in the wrong grade, for example because they moved up before the results were recorded.

1. Go to **Competitions → Results** and choose the closed competition.
2. Open **Grades in this competition**. It lists every member with recorded entries and their recorded grade.
3. Choose the grade they entered in.
4. Click **Save Grades**.

All their entries in that competition move to that grade, and its categories are ranked again from the same scores. If the competition gives awards, check the awards in the old and new grades on the Awards page: those two grades can change again, and you need to publish again once they're complete.

## Who sees the results

Your club makes one choice, in **Competitions → Settings**, under **Results**:

| Setting | What it does | When it locks |
|---|---|---|
| **Private** | The results and top three pages show a competition's results only to someone with its share link. Without it they say "These results aren't public. Members get a link to them by email." There's no past competitions page | Never |
| **Public** | Anyone can see published results on the results and top three pages | Never |
| **Public, with past competitions** | As Public, plus the past competitions page | Never |
| **Show positions and scores** | Past competitions show each image's position, grade and total score | Never |

A new install starts **Private**. This choice doesn't change a member's own page.

Before results are published, the results and top three pages say "Results are not yet available. Please check back later."

### The results share link

Every competition gets a share link when it's created. It's shown under **Share Results** on the Results screen, and members get it in the results email. The link:

- Shows that competition's results whatever your club's setting is.
- Works before results are published too, showing the scores so far. Awards show only once results are published. Only send it early to people you trust, such as the committee.
- Stops working if you click **Generate Results Link** on the Competitions list, which makes a new one. Links in emails already sent stop working too.
- Doesn't work for an archived competition.

### Email the results

On the Results screen:

- **Email Results** sends each member who entered their own detailed results: ranks, scores and votes for their images. Deactivated members are left out.
- **Send to Committee** sends the share link to members marked as committee. You can do this before publishing, so the committee can check.
- **Send to All Members** sends the share link to every active member of the competition's type.

**Email Results** and **Send to All Members** work only once results are published or the competition has closed. See [Emails](emails.md) for the templates and how sending works.

## The results page

The page with `[competition_results]` shows the latest competition with published results, so last month's results stay up until you publish the next. With the share link it shows that link's competition. Add `competition="slug"` to the shortcode to fix it to one competition.

For each category and grade it lists **Position**, the image and its number, who it's by and **Score**, with each image's award beside its score once results are published. Ungraded entries aren't shown. Add `hide_names="true"` to leave names out.

## The top three page

The page with `[competition_top3]` follows the same rules as the results page. For each category and grade it shows **1st Place**, **2nd Place** and **3rd Place** with the image, number, name and score. Because ties share a position, it can show more than three images: every image at positions 1, 2 and 3. It doesn't show awards.

## The past competitions page

When your club chooses **Public, with past competitions**, the page with `[competition_archive]` lists every competition with published results, newest open date first. Each links to its own address: the page's address followed by the competition's slug. That page shows the competition's entered images category by category, in ballot order. Click an image to see it full size.

- A competition joins the list as soon as its results are published, and leaves it if they're hidden. Archived competitions are never listed.
- Names are hidden unless the shortcode has `show_names="true"`. In an interclub competition that shows "Photographer — Club".
- With **Show positions and scores** ticked, each image shows "Position 1 in Advanced, total score 45", and positions 1 to 3 are marked **Top 3**.
- `columns="4"` sets the number of gallery columns, from 1 to 8. The default is 3.
- Members can hide all their images, or single ones, from their member page. An image shows only while its member shows their images and the image itself isn't hidden. In an interclub competition, the club decides.

## The member page

Each member's own page lists every image they've entered, newest first or best position first. Once a competition's results are published, each image shows "Position 2 in Intermediate, total score 38", and any critiques under **What the judges wrote**. A competition that closed without its results being published shows no positions. Entries in an archived competition are listed without their image. See [Members](members.md).

## Exports

### Results CSV

On the Results screen, click **Export Results (CSV)**. You get `results-<slug>.csv` with columns **Competition**, **Grade**, **Category**, **Rank**, **Image Number**, **Member Name**, **Photographer** (interclub only), **Member Email**, **Score**, **Vote Count** and **Filename**. Rows are grouped by grade, then category, then rank, with ungraded entries last. It reads the recorded results once there are any.

### The Export screen

Go to **Competitions → Export**. Each section has its own **Competition** drop-down. Archived competitions are listed here.

| Export | What you get |
|---|---|
| **Export Votes** | `votes-<slug>.csv`, one section per category: a row per voter and a column per image number. A blank means the voter didn't score that image; 0 means that number has no image in the category. Judges, members and password names are listed by name. Votes on disqualified entries are left out |
| **Export Uploading Users** | `uploading-users-<slug>.csv`, one section per category, listing each image's number (in the **ID** column), the member's **Name** and **Email**. Only members who uploaded appear |
| **Export Original Images** | `originals-<slug>.zip` with every full-size original, each named after its member, category and entry number |

If a competition has no votes, **Export Votes** downloads nothing and the page just reloads.

### When originals are discarded

Originals are kept in the media library until you discard them. They're discarded only when:

- You click **Delete Original Images** on the Submissions screen. Thumbnails and slideshow images stay, so the competition still works.
- You tick **Delete After Export** when exporting originals. Only the originals in the ZIP are deleted, after the download has been sent.
- The entry, its member or the whole competition is deleted.

Closing or archiving a competition doesn't discard anything. You can't discard originals while any category is taking votes. If some can't be deleted, the message says how many; deleting again retries them.

## Good to know

- Ties are never broken. Two images on the same total share a position, and the top three page shows both.
- Once a competition has closed, its results can't be hidden. To change them, move the close date into the future first.
- The share link shows scores while voting is still open. Don't send it to all members before you publish.
- **Full Results** and **Top 3 Results** on Voting Controls use the share link, so they work while your club's results are private and before you publish.
- The member page shows positions only for published results, never for a competition that closed unpublished.
- Archived competitions disappear from the Results screen, the results pages and their share links. Export their results first. **Export Votes** for an archived competition gives an empty file, so export votes before archiving too.
- The Image Details page shows the category's short name (its slug) next to **Category:**, not its label.
- Votes matched to a deleted member still count, so deleting a member never changes anyone's score.

# Troubleshooting

This page lists the problems clubs run into most, and the messages the plugin shows when it refuses to do something. Each entry says what you see, why it happens and what to do. Most refusals protect votes or results that already exist, so the fix is usually to do things in a different order rather than to force the change.

If your problem isn't here, look at **Competitions → Logs**. It records every email the plugin hands to your site's mail system, every upload and vote, and other events, and you can filter it by competition, type and date.

## On every plugin screen

### "Missing pages: Upload, Voting, Results."

**Why:** The warning shows at the top of every plugin screen except the Setup Wizard. It names each of the upload, voting and results pages that can't be found: not set in **Settings**, and no published page has its shortcode. The upload and voting pages can also be set on the open competition's Settings tab. The Top 3, member and archive pages are optional and never named.

**What to do:** Click **Run Setup Wizard**, or publish the pages yourself and set them in **Settings**.

### "Missing pages: Upload. The page saved in Settings isn't published, or its address has changed."

It can also say the page is saved in the competition that's open, by name.

**Why:** An address is saved for the page, but it doesn't lead to a published page on your site. The page is in the Bin, deleted, private, a draft or scheduled, or its address has changed. Moving a page under another one doesn't usually matter, because WordPress sends visitors on to the new address. The plugin doesn't switch to another page. Until it's fixed, emails that need the link are refused, such as upload links, voting links and the results link, and the message says why. The page saved in **Settings** is checked even when the open competition has a working one of its own, because the next competition would copy it. Addresses on another site can't be checked, so they're never named.

**What to do:** Publish or restore the page at the same address, and the warning goes. Or correct the address where the warning says it's saved:

- **Upload and voting pages:** in **Settings**, and on the **Settings** tab of each competition that has the old address. A competition keeps its own copy, so correcting one doesn't correct the other.
- **Results and top 3 pages:** only in **Settings**. Every competition uses those. The warning never names the Top 3 page, but its links also go missing while its page isn't published.

## Competitions and dates

### "These dates overlap …, and only one competition can be open at a time."

**Why:** Only one competition can be open at once. The new dates run into another competition that hasn't closed yet, often last month's, or one saved with no close date at all.

**What to do:**

1. Click the competition named in the message.
2. Give it a close date on or before the new competition's open date, or press **Close Competition** on its row in the list.
3. Save the new competition again.

Remember a competition closes at the very start of its close date, so last month's competition can close on the same day the new one opens.

### "The close date must be after the open date."

**Why:** The close date is on or before the open date, so the competition would never be open. A close date on the same day as the open date is refused too. If you changed only one of the dates, it's compared with the other date already saved.

**What to do:** Pick a close date after the open date and save again. The form keeps what you typed, so you only need to fix the date. To close a competition now, set its close date to today (its open date must be earlier) or press **Close Competition** on its row in the list.

### "More than one competition is open: …"

**Why:** Competitions saved by older versions of the plugin may still overlap. Voting Controls, the upload page and the voting page all use the one that opened most recently.

**What to do:** Close the ones you aren't running. Use **Close Competition** on each one's row on the **Competitions** screen, or give it an earlier close date.

### Voting Controls says "No open competitions found."

**Why:** Voting Controls works only on a competition inside its dates. Either the open date hasn't come, or the close date has passed.

**What to do:** Edit the competition and check its **Open Date** and **Close Date**. If the close date passed too soon, move it into the future.

### The upload page says "No active competition is currently accepting uploads."

**Why:** No competition is inside its dates. A competition created for next month stays Scheduled until its open date.

**What to do:** Check the dates on the **Competitions** screen. Members can't upload before the open date.

### "The competition closed before its judges had scored every image."

**Why:** The close date passed while a category was still being judged, so some scores are missing.

**What to do:** Move the close date into the future, then finish judging on **Voting Controls** and close voting there.

## Uploads

### A member's upload is refused as too big

The member sees "That image is too big. Check the size limit under the upload form."

**Why:** Two limits apply, and the lower one wins:

- the competition's **Max File Size (MB)**, set on its type or its own Settings tab (5 MB unless you change it);
- your web server's PHP limits, `upload_max_filesize` and `post_max_size`.

The upload page always shows the limit that really applies, under the file picker: "Max size: … MB". If that number is lower than the one you set, your server's limit is the smaller one.

**What to do:**

- Ask the member to export a smaller JPEG. The plugin resizes big images anyway, so pixel size isn't a problem, only file size.
- To allow bigger files, raise **Max File Size (MB)** (up to 50) and ask your host to raise `upload_max_filesize` and `post_max_size` to match. On some hosts the change only takes effect once PHP is restarted, so check the number on the upload page afterwards.

### "That file type isn't allowed." or "That file isn't a valid image."

**Why:** Only JPEG files (`.jpg` or `.jpeg`) are accepted. A PNG, HEIC or TIFF is refused, and so is a file renamed to `.jpg` that isn't really a JPEG.

**What to do:** Ask the member to export the image as a JPEG from their editing software.

### "You've already uploaded the maximum number of images for this category."

**Why:** The category's quota is full for that member.

**What to do:** The member deletes one of their images first, or you raise the quota on the competition's Settings tab while uploads are still open.

### "Voting has started in this category, so it can't take new entries." or "This category already has votes …"

**Why:** Once a category's voting has started, or it has any votes, its entries are fixed so every ballot covers the same images.

**What to do:** Only if you really mean to start that category again: reset it on **Voting Controls**, ticking **Also clear all votes for this category** if it has votes.

### Uploads won't reopen

The **Reopen** or **Open Uploads** button is greyed out. Hover over it to see why:

| Message | What to do |
| --- | --- |
| "Hide results before reopening uploads." | Hide the results on **Voting Controls** first. |
| "The entries are finalised. Undo finalising before reopening uploads." | Undo finalising on the **Finalise Entries** page. |
| "Close voting before reopening uploads." | Close voting in the open category. |
| "Voting has started in … Reset that category before reopening uploads." | Reset the named categories on **Voting Controls**. |
| "Votes have been cast, so uploads can't reopen. Reset the competition and clear its votes first." | Use **Reset Voting** on the competition's row and untick **Keep the votes**. |

### "Uploads are already closed." or "Uploads are already open."

**Why:** Uploads were changed after your page loaded: by a double click, in another tab, or by someone else. Your click changed nothing.

**What to do:** Nothing, if that's how you want them. The page now shows whether uploads are open, and its button is up to date.

## Links and emails

### A member says they never got their upload link

**Why**, in the order to check:

1. The member is deactivated, or has no email address.
2. Your club has more than one competition type, and the member has none, or a different one. A notice on every admin screen counts active members with no type.
3. Their grade is one the competition's type leaves out. Their old link then shows "Your grade isn't part of this competition, so you can't enter it."
4. The competition is for selected entrants, and they aren't one.
5. They asked for a link in the last 5 minutes. The plugin sends at most one upload email to a member every 5 minutes.
6. The email went to spam, or your site can't send mail.

**What to do:**

1. Go to **Competitions → Members** and find the member.
2. If **Send Upload Email** is greyed out, the member is inactive, has no email, isn't an entrant or no competition is open. Fix that first.
3. Click **Send Upload Email**. This sends straight away, whatever the 5-minute limit.
4. Or click **Upload Link** to open their link, and copy it to them yourself.
5. Check **Logs** for an email entry. If the email is logged but never arrived, the problem is your site's mail delivery: talk to your host, or use an SMTP plugin.

An upload link works for two weeks. After that the member asks for a new one on the upload page, or you send it again.

### Entrants of a sign-up competition didn't get their upload links when uploads opened

**Why:** The plugin sends them by a scheduled WordPress task at the open date. It runs on the first visit to the site after that, and not at all if your host has switched WordPress's scheduled tasks off.

**What to do:** Click **Send Upload Emails** on the competition's row on the **Competitions** screen.

### A member lost their voting link

**Why:** Voting links last until the competition closes (a week if it has no close date). Asking for a new link replaces the old one, so an older email stops working.

**What to do:**

- The member types their email address on the voting page again. They get a new link, at most once every 5 minutes.
- Or, on **Voting Controls**, under **Voting links**, pick them in **Send new links to one member whose links didn't arrive** and click **Send links**.
- Or use **Send Voting Links** on their row on the **Members** screen.

A member who has voted in every open category gets no new link.

### "Voting links for the open categories have already been sent. Send a link to one member instead."

**Why:** **Email voting links** goes out once per category. Sending again would replace the links of members part-way through voting.

**What to do:** Send links one member at a time, as above.

### A judge lost their link

**What to do:**

1. Edit the competition and open its **Settings** tab.
2. Under **Judges**, copy the judge's address from the **Link** column, or click **Send link**.

A judge's link stays the same for the whole competition, and works for as long as the judge is chosen for it. Before a category opens, it says "Scoring isn't open yet." with a **Check again** button. If it says "Judges are scoring this competition." instead, the link is wrong or the judge was taken off the competition: check they are still chosen, then send the link again. See [Judges](judges.md).

### A notice says "Sending … stopped at 12 of 40."

**Why:** Emails to many members go out in small batches from the page that sent them. Someone left that page before it finished. After 5 minutes without progress, every admin screen shows this notice.

**What to do:** Click **Carry on** to send the rest without emailing anyone twice, or **Discard** to drop them. Next time, keep the page open until it says the emails have been sent. Newsletter emails are the exception: they carry on in the background.

### Members weren't told voting is open

**Why:** The "voting opened" email is off until you switch it on in **Email Templates**. It's never sent in a judged competition, nor when members vote with emailed links (they get their links instead). If no voting page is set, or the saved one isn't published, Voting Controls warns "Members weren't emailed that voting is open." and says why.

**What to do:** Switch the email on, and check the voting page in **Settings**. See [Emails](emails.md).

## Voting Controls

### "ERROR: Some members have submitted images but don't have a grade from the club's list!"

**Why:** Results are ranked by grade, so an entrant with no grade, or one not on the club's list, would have no place. Voting Controls stops until it's fixed.

**What to do:** Click **Go to Members Page to Assign Grades** and give each named member a grade.

### "Voting is open in …, so it can't be opened here."

**Why:** Only one competition takes votes at a time. An older competition that's still open has a category taking votes.

**What to do:** Click **Go to Competitions** and close that competition. Closing it closes its voting.

### The steps are greyed out with a warning

| Message | What to do |
| --- | --- |
| "Close uploads before starting the voting workflow." | Press **Close Uploads** in the bar at the top. |
| "Hide results before starting the voting workflow." | Press **Hide** next to **Results**. |
| "This competition leaves unpaid entrants out of judging, so finalise its entries before starting the voting workflow." | Finalise the entries first. See [Running a competition](running-a-competition.md). |

### **Open Voting** is greyed out

| Message | What to do |
| --- | --- |
| "Close voting in the other category first." | Only one category takes votes at a time, unless the competition lets several take votes at once. Close the other one. |
| "This competition is judged live, so choose its judges before opening voting." | Choose judges on the competition's Settings tab. |
| "This competition is closed, so voting can't open." | Move the close date into the future. |

### "That category has moved on since this page loaded. Reload Voting Controls."

**Why:** Someone moved the category on in another tab or on another computer.

**What to do:** Reload the page and carry on from where it now is.

### "No images found in any category."

**Why:** Nobody has uploaded yet, or every entry was left out when the entries were finalised.

**What to do:** Check **Submissions**.

## Results

### The results page says "These results aren't public."

**Why:** Your club's results are set to **Private**, which is how new installs start. Only the results share link shows them.

**What to do:** Choose **Public** in **Settings → Results**, or email members the results link. See [Results](results.md).

### The results page says "Results are not yet available."

**Why:** The results haven't been published.

**What to do:** Publish them from **Voting Controls** once every category is done, or from the **Results** screen if the competition has closed.

### "Give every award on the Awards page before publishing results."

**Why:** The competition gives awards, and some category and grade is missing one. The message lists which.

**What to do:** Open **Awards** and give the missing ones.

### "Results can't be hidden after the competition has closed."

**Why:** After a competition closes, its results are fixed.

**What to do:** To correct them, move the close date into the future, hide the results, fix what's wrong, and publish again. See [Results](results.md).

### "Only a competition that has closed can be published here."

**Why:** The **Results** screen publishes only closed competitions. The running one is published from **Voting Controls**.

**What to do:** Use **Publish Results** on **Voting Controls**.

## Settings that won't change

Some settings lock once something depends on them. The screen explains why when you try.

| Setting | Where | Locks when | To unlock |
| --- | --- | --- | --- |
| Removing a grade | **Settings** | A member holds it. | Move those members to another grade. |
| **Type** of a competition | Competition's **General** tab | It has entries. | Remove the entries, or create a new competition. |
| Whether a type's entrants are clubs | **Competition Types** | Any competition, archived or not, has the type. | Make a new type. |
| **Who scores**: to or from Judges | Competition's **Settings** tab | Votes have been cast. You can still switch between the two member options. | Reset the competition's votes. |
| **Let several categories take votes at once** | Competition's **Settings** tab | Voting has started. | Reset the competition. |
| **Judges score live** | Competition's **Settings** tab | Voting has started. | Reset the competition. |
| **Judges write critiques** | Competition's **Settings** tab | Voting has started or there are votes. | Reset the competition and clear its votes. |
| **Who may enter** | Competition's **Entrants** tab | Voting has started, or the competition has closed. | Reset the competition. |
| Adding or clearing an entry fee, and leaving unpaid entrants out | Competition's **Entrants** tab | The entries are finalised. | Undo finalising. |
| Adding or removing awards | Competition's **Settings** tab | Any award has been given, and for good once results are published. Renaming and reordering still work. | Take the given awards away on the **Awards** page, before publishing. |
| Regenerating entry numbers | **Submissions** | Entries are finalised, or voting has started. | Undo finalising, or reset the competition's voting. |
| Changing an entry's status | **Submissions** | The results are recorded, or the competition has closed. | Hide the results, or move the close date into the future. |

"Judges score live" can't be on with "Let several categories take votes at once", or with "Judges write critiques". The screen refuses either pair.

## After updating the plugin

### Do I need to do anything to upgrade the database?

**Why:** Some updates change how the plugin stores its data. The plugin upgrades its own database on the first page load after the update, on the public site or the dashboard. There's no button and no notice.

**What to do:**

1. Back up your database before you update. Release notes say so when an update changes data.
2. Update the plugin.
3. Load any page of the site, then check **Voting Controls** and the **Competitions** list look as you expect.

If a step of the upgrade fails, the plugin leaves its database version where it was and tries that step again on the next page load. Nothing tells you this happened, so if something looks wrong after an update, ask whoever runs your hosting to check the PHP error log.

### Pages or links stopped working after an update

**What to do:** Read the plugin's upgrade notice for that version first. For example, version 0.7.0 made links to members' own pages sent before the update stop working; members ask for a new one on the page.

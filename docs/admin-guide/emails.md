# Emails

The plugin emails members their upload links, voting links and results, emails judges their judging links, and tells the organiser about new sign-ups. This page lists every email it sends, who gets it and what sends it. It also covers the **Email Templates** screen, where you change the wording, how big sends go out in batches, and the **Logs** screen, which records every email sent.

## Before you start

Set the sender on **Competitions → Settings**, under **Email Configuration**:

| Setting | What it does | When it locks |
|---|---|---|
| **From Name** | The sender name on every plugin email, such as "Photo Club Competitions". Blank uses WordPress's default. | Never. |
| **From Email Address** | The sender address. Blank uses WordPress's default. | Never. |
| **Organiser Email Address** | Where emails for the organiser go, such as a new registration. Blank uses the From Email Address, and if that's blank too, the site's admin email. | Never. |

The plugin sends through WordPress. If emails don't arrive, the usual fix is an SMTP plugin on the site, not a setting here. See [Troubleshooting](troubleshooting.md).

Every email:

- has the site's name in square brackets at the start of its subject, such as "[Riverside Camera Club] Vote in March Open";
- ends with "This email was sent by" and the site's name;
- is logged on the **Logs** screen once it's sent.

## Two kinds of email

- **Requested emails** go because you pressed a button or someone asked for a link. They always send, and you can't switch them off.
- **Notifications** go automatically when something happens. Each has an **Enable this email notification** box on the Email Templates screen. There are three: **Voting opened** and **Submission confirmed** (off until you switch them on) and **Registration received** (on until you switch it off).

Newsletters are the only emails members can unsubscribe from. See [Members](members.md#opting-out-of-newsletter-emails).

## Every email the plugin sends

The names below are the ones on the Email Templates screen.

| Email | Who gets it | What sends it | Can switch off? |
|---|---|---|---|
| **Upload link** | A member who may enter the competition. | See [Upload links](#upload-links) below. | No |
| **Newsletter** | Active members of the competition's type who haven't unsubscribed and aren't already entrants. | **Send to N members** on **Competitions → Send newsletter**. | No, but members can unsubscribe |
| **Voting opened** | Active members of the competition's type. | Automatic, when voting opens in a category while none of the competition's other categories is taking votes. Only when members vote with the voting password. | Yes. Off by default |
| **Voting link** | Members who may vote and haven't voted yet. One email holds a button for each category taking votes. | **Email voting links** on Voting Controls (once per category); **Send links** for one member on Voting Controls; **Send Voting Links** on a member's row; or a member asks on the voting page. | No |
| **Results published** | Committee members, or all active members of the competition's type. | **Send to Committee** or **Send to All Members** under **Share Results** on the Results screen. | No |
| **Detailed results** | Each active member who entered the competition. | **Email Results** on the Results screen. | No |
| **Submission confirmed** | The member who uploaded. | Automatic, each time a member uploads an image. | Yes. Off by default |
| **Judge link** | A judge chosen for the competition. | **Send link** or **Send link to all judges** in the **Judges** section of the competition's **Settings** tab. | No |
| **Your entries link** | A member who asks for a link to their member page. | The member types their address on the member page. | No |
| **Finish signing up** | Someone signing up for a competition. | They type their address on the registration page. | No |
| **Registration confirmed** | Someone who has just finished signing up. | Automatic, when they finish from the emailed link. | No |
| **Registration received** | The organiser (Organiser Email Address). | Automatic, each time someone finishes signing up. | Yes. On by default |

### Upload links

The **Upload link** email holds the member's own link to the upload page. The link works for 14 days. Sending it again before then sends the same link; sending it after it has expired sends a new one that works for another 14 days. It goes:

- **To everyone who may enter**, when you click **Send Upload Emails** on a competition's row on the Competitions screen. Only open competitions have this action. Members already emailed in the last 5 minutes are skipped.
- **To one member**, when you click **Send Upload Email** on their row on the Members screen. This always sends.
- **To an entrant you add** to a selected-entrants competition while uploads are open, straight away. Each entrant on the **Entrants** tab also has a **Send upload link** button while uploads are open.
- **Automatically when uploads open**, in a competition that takes registrations: once, to every entrant who hasn't had one yet. Reopening uploads or moving the open date afterwards sends nothing more.
- **To a member who asks** on the upload page. They can ask once every 5 minutes.

Someone who signs up while uploads are open gets their link in the **Registration confirmed** email instead.

### Results emails

Both results emails wait until the results are recorded: **Email Results** and **Send to All Members** only work once the results are shown, or once the competition has closed. **Send to Committee** works before then, so the committee can check the results first.

**Send to Committee** and **Send to All Members** need the competition's results share link and a results page. Without them the Share Results box says what's missing.

The **Detailed results** email lists each of the member's images with its position, total score and, unless judges scored it, each vote. Judges' written critiques appear once results are published. In an interclub competition it also shows the club's panels and place in its grade. See [Results](results.md).

## Change an email's wording

![The Email Templates screen showing the Upload link template with its subject, body and merge tags](images/email-templates.png)

1. Go to **Competitions → Email Templates**. Each kind of email has its own card.
2. Find the email. The description under its name says when it's sent.
3. For a notification, tick or untick **Enable this email notification**.
4. Change the **Subject Line** and **Email Body**. Use the merge tags listed under the body.
5. Click **Save Email Templates** at the bottom. One button saves every card.

A card you've changed shows **Edited** next to its name.

**Go back to the default wording**

1. Click **Restore default** on the card. It fills in the default subject and body.
2. Click **Save Email Templates**. Nothing changes until you save.

Emptying the subject or the body and saving has the same effect: that field goes back to the default.

| Setting | What it does | When it locks |
|---|---|---|
| **Enable this email notification** | Switches a notification on or off. Only on the three notifications. | Never. |
| **Subject Line** | The subject. The site's name in brackets is added in front when it's sent. | Never. |
| **Email Body** | The message, in a simple editor with bold, italics, lists and links. | Never. |

What the screen shows is what members get. A change applies to every email sent after you save, including ones still going out in a batch.

## Merge tags

Merge tags are words in curly brackets that the plugin fills in for each recipient. Type them exactly as shown.

**In every email**

| Tag | Becomes |
|---|---|
| `{member_name}` | The recipient's name. In **Finish signing up** and **Registration received** there is no name yet, so it becomes the email address. |
| `{competition_title}` | The competition's title. A `{grade}` in the title becomes the member's own grade name. Empty in **Your entries link**, which isn't about one competition. |
| `{site_name}` | The site's name. |

**Upload link**

| Tag | Becomes |
|---|---|
| `{upload_link}` | The member's own upload link. |
| `{voting_page}` | The voting page's address. |
| `{fee_info}` | The entry fee and how to pay. Empty when there's no fee. |
| `{voting_info}` | A paragraph saying where members can vote. Empty when judges score the competition. |
| `{archive_info}` | A paragraph saying whether the member's images show in past competitions, with a link to their member page. Empty while past competitions are off. |

**Newsletter**

| Tag | Becomes |
|---|---|
| `{dates_info}` | A sentence saying when the competition opens and, if it has a close date, when it closes. |
| `{open_date}` | The open date. |
| `{close_date}` | The close date. Empty when there is none. |
| `{fee_info}` | The entry fee, without how to pay. Empty when there's no fee. |
| `{entry_info}` | How to enter, with a **Sign up** button to the registration page, or a button to the upload page when everyone in the type can enter. Empty when members can't enter by themselves. |
| `{unsubscribe_link}` | The member's own link to stop newsletters. If you remove it, the plugin adds the unsubscribe paragraph at the end anyway. |

**Voting opened**

| Tag | Becomes |
|---|---|
| `{voting_page}` | The voting page's address. |
| `{close_date}` | The competition's close date. |

**Voting link**

| Tag | Becomes |
|---|---|
| `{voting_links}` | A button for each of the member's voting links, one per category. If a saved template doesn't have it, it replaces the old `{voting_link}` button, or goes at the end. |
| `{voting_link}` | The member's link for the first category only. Use `{voting_links}` instead when several categories take votes at once. |
| `{close_date}` | The competition's close date. |

**Results published**

| Tag | Becomes |
|---|---|
| `{results_page}` | The private link to the results. |
| `{results_share_link}` | The same as `{results_page}`. |

**Detailed results**

| Tag | Becomes |
|---|---|
| `{results_table}` | The member's images with their positions, scores and votes. |

**Submission confirmed**

| Tag | Becomes |
|---|---|
| `{member_grade}` | The member's grade, as the competition's type names it. |
| `{category_name}` | The category the image went into. |
| `{current_count}` | How many images the member has now uploaded to that category. |
| `{quota}` | How many images the category takes from each member. |

**Judge link**

| Tag | Becomes |
|---|---|
| `{judge_link}` | The judge's own link. |
| `{judge_name}` | The judge's name. |

**Your entries link**

| Tag | Becomes |
|---|---|
| `{member_page_link}` | The member's own link to their member page. It works for 7 days. |

**Finish signing up**

| Tag | Becomes |
|---|---|
| `{registration_link}` | The link to finish signing up. It works for 7 days, or until registration closes. |

**Registration confirmed**

| Tag | Becomes |
|---|---|
| `{fee_info}` | The entry fee and how to pay. Empty when there's no fee. |
| `{upload_info}` | A paragraph with the upload link while uploads are open. Empty before then. |
| `{announcement_info}` | A paragraph saying they may get newsletters, with their own link to stop them. Empty if they've already stopped them. |

**Registration received**

| Tag | Becomes |
|---|---|
| `{entrant_name}` | The entrant's name. |
| `{entrant_email}` | The entrant's email address. |
| `{entrant_grade}` | The entrant's grade. |
| `{fee_status}` | "Entry fee €20: Unpaid." or similar. Empty when there's no fee. |

Tags that become whole paragraphs or buttons (`{fee_info}`, `{voting_info}`, `{archive_info}`, `{entry_info}`, `{voting_links}`, `{results_table}`, `{upload_info}`, `{announcement_info}`) only work in the body. Put each on a line of its own.

## Checking an email before it goes

There's no test-send button. Two ways to see an email:

- **Newsletter:** the **Send newsletter** screen shows a **Preview** of the email as the first recipient will get it, before you send.
- **Anything else:** add yourself as a member and use the email's normal button on yourself, such as **Send Upload Email** on your own row on the Members screen.

## Sending to many members

Emails to many members go out in batches of 5, so a big send can't time out. This applies to upload links, newsletters, voting opened, voting links, results published and detailed results. Judge links and the one-member buttons send straight away.

While a batch is going out, the page you sent it from shows "Progress: X of Y emails sent". When it finishes it says how many were sent, how many were skipped and why, and lists any that failed.

1. **Keep the page open until it says the emails were sent.** The page itself sends each batch.
2. If you leave early, or your connection drops, sending pauses. After 5 minutes without progress, every admin page shows a notice such as "Sending voting links for March Open stopped at 12 of 40." with two links:
   - **Carry on** takes you back to the page and resumes. Nobody is emailed twice.
   - **Discard** cancels the rest.
3. If the page says "Sending stopped: the server returned an error", your login may have expired. Reload the page to carry on, or click **Try again**.

**Newsletters are different.** You can leave the page straight away. Anything left is sent in the background a few minutes later, using WordPress's scheduled tasks, which run when someone visits the site.

Pressing a send button again while the same send is still going out picks up the send already running, rather than starting a second.

**Why members are skipped**

| Email | Skipped because |
|---|---|
| Upload link | They were emailed an upload link in the last 5 minutes. |
| Newsletter | They unsubscribed or entered since you pressed send, or the competition has opened. |
| Voting opened | The notification was switched off. |
| Voting link | They've already voted, or can no longer vote. |

Members deactivated or deleted after you press send are left out and don't count.

The batch size is set by the site, not on a screen. Whoever runs the site can change it with `CLUB_COMPETE_EMAIL_BATCH_SIZE` in `wp-config.php`.

## The Logs screen

**Competitions → Logs** opens **Competition Logs**, a record of emails sent, uploads, votes, settings changes and other events, newest first, 50 to a page.

- Every email sent is logged as "Email sent to *name*: *email*", such as "Email sent to Mary Byrne: Upload link". **View** in the **Details** column shows the address it went to.
- Filter by **Competition**, **Category** (Email, Voting, Upload, Competition or Settings), **Event Type**, **From Date** and **To Date**, then click **Filter**. **Clear Filters** resets them. Archived competitions are listed too, marked **(Archived)**.
- **Export to CSV** downloads the entries that match your filters.
- Events not about one competition show **Global** in the Competition column. Events about a competition that has since been deleted show **Unknown**.
- Some problems only show here. For example, if a member asks for an upload link and no upload page is set, or the saved one isn't published, the member just sees that it failed, and the log says why.

### How long logs are kept

Many log entries name a member and hold their email address. Choose how long to keep them on **Competitions → Settings**, under **Logs**:

| Setting | What it does | When it locks |
|---|---|---|
| **Keep logs forever** | Nothing is deleted. The default. | Never. |
| **Delete log entries older than N months** | Once a day, entries older than that many months are deleted. Must be a whole number, 1 or more. | Never. |

The top of the Logs screen says which you've chosen, with a link to **Change how long logs are kept**. Deleting a member also deletes every log entry about them. See [Privacy](privacy.md).

## Good to know

- **Notifications you haven't switched on don't send.** New sites send neither **Voting opened** nor **Submission confirmed** until you tick **Enable this email notification** and save.
- **Voting opened only goes when members vote with the password.** With emailed voting links, members get their **Voting link** email instead. In a judged competition, members aren't emailed about voting at all.
- **Voting opened needs a voting page.** If none is set, or the saved one isn't published, Voting Controls warns you and nobody is emailed.
- **Email voting links works once per category.** Sending again would replace the links of members part-way through voting. For a member whose link didn't arrive, use **Send links** on Voting Controls or **Send Voting Links** on the Members screen.
- **A new voting link replaces the old one** for that category, whoever sends it.
- **Deactivated members get none of the emails sent in batches,** and the one-member buttons refuse them. Their stored address is deliberately undeliverable.
- **Results emails can't go early to everyone.** Only the committee can get the results link before the results are shown or the competition closes.
- **Send to Committee ignores type:** it goes to every active committee member.
- **Unsubscribing only stops newsletters.** A member who unsubscribed still gets upload links, voting links, results and notifications.
- **Registration received goes to one address:** the Organiser Email Address, not to committee members.
- **Changing a template doesn't resend anything.** It only affects emails sent afterwards.

See also: [Members](members.md), [Running a competition](running-a-competition.md), [Judges](judges.md), [Results](results.md), [Troubleshooting](troubleshooting.md).

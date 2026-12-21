# Privacy

Use this page to answer a member's or judge's question about their data, or a request to see or delete it. It lists what the plugin holds about each kind of person, what WordPress's **Export Personal Data** and **Erase Personal Data** tools do with it, and the settings that limit how long things are kept and who sees them. The plugin adds its own exporters and erasers to those WordPress tools, so you handle requests the same way as for any other WordPress data.

## What the plugin holds

### Members

- Name, email address and grade, their competition type, and whether they're active or deactivated.
- Whether they've stopped emails about future competitions, and which of their images they've hidden from past competitions.
- Their entries: the voting image, thumbnail and original of each, the category, when it was uploaded and its status. In an interclub competition, each entry's photographer name too.
- Whether they've paid each competition's entry fee, in competitions that charge one.
- Their upload links and voting links.
- Their recorded results: each entry's total score, number of votes, grade and position.
- The votes they cast. A vote cast with a voting link is tied to the member. A vote cast with the club's voting password is tied only to the name typed.
- What judges wrote about their images.
- Log entries about them, such as the emails sent to them.

### Judges

- Name and email address, and when they were added.
- The competitions they're chosen for, and when their link was last emailed.
- The scores and critiques they submitted.
- Their draft ballots: scores and critiques saved but not submitted.
- Log entries about the emails sent to them.

### People signing up

While someone is part way through signing up for a competition (see [Members](members.md)), the plugin holds their name, email address, grade, the competition, and whether they ticked the box to opt out of emails about future competitions. This is deleted when they finish signing up, and otherwise once a day after their 7-day link has expired.

### Interclub photographers

A club types the name of the photographer for each entry. The plugin holds only that name, not an email address, so a request made with an email address can't find it. You can correct or clear a photographer's name on the **Submissions** screen at any time, even after results are recorded. Deleting the club, or the entry, removes the name. See [Interclub competitions](interclub.md).

### On voters' devices

When a member votes with the club's voting password, the voting page remembers their name and the password in a cookie on that device for a year, to fill in the form next time. When members vote with emailed links and the competition has a voting password, the page remembers the password for 12 hours.

## Export someone's data

1. Go to **Tools → Export Personal Data**.
2. Type the person's email address and click **Send Request**. WordPress emails them to confirm the request.
3. Once they've confirmed, download the export or send it to them from the request's row.

The export runs three plugin exporters. Each looks for the email address and returns nothing if it doesn't find it.

### Photo Competition Manager (members)

Covers every member with the address, active or deactivated.

| Group | What it holds |
|---|---|
| Competition member | Name, email, grade, whether active, and whether emails about future competitions are on or off |
| Competition entries | For each entry: competition, category, entry ID, when uploaded, status, photographer (interclub), the image's address, and the original's address while it's kept |
| Competition entry fees | For each competition with a fee: the fee and whether they paid |
| Competition results | For each recorded result: competition, category, entry ID, total score, votes, grade and position |
| Critiques of competition entries | Each critique of their images, without the judge's name |
| Votes cast | For each vote: competition, category, the entry ID voted on and the score |
| Emails sent | The date and kind of each log entry about them |

It leaves out:

- the values of their upload and voting links
- anything about another member, such as whose entry each of their votes was for
- which judge wrote each critique
- the details of each log entry beyond its date and kind
- password votes cast under a different or earlier name (see below)

If the address belongs to no member, this exporter still lists the log entries about it, such as the emails sent to a judge or to someone who never finished signing up.

### Photo Competition Manager judges

Covers every judge with the address.

| Group | What it holds |
|---|---|
| Competition judge | Name, email, and when they were added |
| Competitions judged | For each competition: title, open and close dates, whether the judge link was sent and when |
| Scores and critiques submitted | For each score: competition, category, image number, score and critique. A critique you edited says when. |
| Scores and critiques not submitted | The same, from their draft ballots |

It never includes the judge's link, anything about who entered the images, or anything about other judges. The emails sent to a judge are listed by the members exporter, as above.

### Photo Competition Manager registrations

Lists sign-ups from the address that haven't been finished: competition, name, email, grade, when they signed up, and whether they opted out of emails about future competitions.

## Erase someone's data

1. Go to **Tools → Erase Personal Data**.
2. Type the person's email address and click **Send Request**. WordPress emails them to confirm.
3. Once they've confirmed, erase the data from the request's row.

Erasing runs three plugin erasers, one for each exporter above.

### Erasing a member

This does the same as deleting the member on the **Members** screen, for every member with the address. It deletes:

- their record, settings and place as an entrant in any competition
- their entries, with the images, originals and any critiques of them, and the votes on them
- their upload and voting links
- every log entry about them

It keeps:

- the votes they cast, so no competition's scores change. Votes cast with a voting link lose the link to them. Password votes under their current name are renamed "Former member #" and the number their record had.
- their recorded results. Each entry keeps its total score, grade and position, shown as a former member's, with no name or image.

WordPress then tells you some data was kept: "The votes this member cast are kept without their name, so the results of past competitions don't change."

If the address belongs to no member, the eraser deletes the log entries about it instead.

### Erasing a judge

This does the same as deleting the judge on the **Judges** screen (see [Judges](judges.md)). It deletes their record, their place in every competition, their draft ballots and the log entries about the emails sent to them. It keeps the scores and critiques they submitted, without their name, so no totals change. Admin screens then show those scores as **Former judge #N**.

It's refused while a competition they judge is being judged live with a category open. WordPress shows the error and leaves the request open: close voting in that category, then erase again.

### Erasing a sign-up

This deletes any unfinished sign-ups from the address.

## Suggested privacy policy text

Go to **Settings → Privacy** and open the **Policy Guide**. Under **Photo Competition Manager** you'll find suggested paragraphs you can copy into your privacy policy. They cover what the club holds about members and judges and why, what deleting a member keeps, how password votes are matched, critiques, and interclub photographers. Read them against how your club works before you use them. In particular, the text says originals are kept "until we discard it after the competition": the plugin doesn't discard them for you (see below).

## Keep logs for a limited time

The plugin logs emails sent, uploads, votes and other events. Many log entries name a member and hold their email address. By default logs are kept forever.

1. Go to **Competitions → Settings** and find **Logs**.
2. Choose **Delete log entries older than** and type a number of months, 1 or more.
3. Click **Save Settings**.

Entries older than that are deleted once a day.

| Setting | What it does | When it locks |
|---|---|---|
| **Keep logs forever** | Never deletes log entries. The default. | Never |
| **Delete log entries older than *N* months** | Deletes older entries once a day. | Never |

## Originals

The original of each entry is the full-size file the member uploaded. The plugin keeps it in the media library as private media, so only people who can read private media, such as administrators and editors, see it there. Anyone who has a file's address can still open it.

The plugin doesn't delete originals on its own. Once you've finished with them, either:

- on **Competitions → Submissions**, choose the competition and click **Delete Original Images**, or
- on **Competitions → Export**, export the originals and tick **Delete original images from media library after export**.

Both keep the thumbnails and the images used for voting and the slideshow. The entries stay. The copies the plugin makes for voting and the slideshow don't keep the image's EXIF, IPTC or XMP data, which can name the photographer. The original keeps it.

## Who sees results and names

| Where | Who sees it | Names |
|---|---|---|
| Results page and top three page | Set by **Who sees published results** on **Competitions → Settings**. **Private** (the default for new installs) needs the competition's results share link, which members get in the results email. **Public** shows them to anyone. | Shown, unless the results page's shortcode has `hide_names="true"` |
| Past competitions page | Only with **Public, with past competitions** | Hidden unless the shortcode has `show_names="true"`. Members can hide their own images. |
| Member page | Only the member, through a link emailed to them | Their own entries only |
| Score slideshow | The room | Nobody's name. In an interclub competition, the club's. |
| Voting page | Voters and judges | Image numbers only |

In a judged competition, results pages and the results email show only each image's total and position. Judges' names are never shown outside wp-admin. See [Results](results.md) for publishing.

## Good to know

- A member's export includes critiques of their images even before results are published, although the member can't read them anywhere else until then.
- Exports and erasures match password votes by the member's current name only, ignoring case, accents and surrounding spaces. Votes under a different or earlier name aren't in the export, and keep the name typed after erasure. Two members with the same name can't be told apart. Votes cast with emailed voting links don't have this problem.
- An address can belong to a member and a judge at once. Erasing it removes both.
- Deleting a judge keeps their critiques. The entrant can still read them, without a name.
- Deleting a competition deletes its entries, votes, critiques, judges' drafts and links, entrants and recorded results with it.
- The suggested policy text doesn't mention unfinished sign-ups or the voting page's cookies. Add them yourself if your policy should.

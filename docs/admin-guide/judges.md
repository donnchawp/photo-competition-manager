# Judges

Use this page when people outside the club score a competition instead of the members. The club keeps one list of judges, each a name and an email address, apart from its members. You choose judges for each competition, and each one gets a private link to score from. Judges can score at their own pace before the club night, score live in front of the room, or write a critique of each image as they score it. An image's total score is the sum of the judges' scores.

A competition is judged when its **Who scores** setting is **Judges**. Then only its judges score: members get no voting links, the voting password does nothing, and members aren't sent the "voting opened" email. See [Competition types](competition-types.md) for the type's default and [Running a competition](running-a-competition.md) for the voting steps.

## Add, edit or delete a judge

The **Judges** screen is in the **Competitions** menu.

To add a judge:

1. Go to **Competitions → Judges**.
2. Under **Add Judge**, type the judge's **Name** and **Email**.
3. Click **Add Judge**.

To change a judge's name or email:

1. Go to **Competitions → Judges**.
2. Click **Edit** beside the judge.
3. Change the **Name** or **Email** and click **Update Judge**.

To delete a judge:

1. Go to **Competitions → Judges**.
2. Click **Delete** beside the judge.
3. Read the confirmation and click **Delete Judge**.

Deleting a judge removes:

- their name and email address
- their place in every competition, and with it their links
- their draft ballots (scores and critiques they saved but didn't submit)
- the log entries about the emails sent to them

It keeps the scores they submitted, so no competition's totals change. It also keeps their critiques, without their name. Admin screens that list voters, such as the image details on the **Results** screen and the votes export, then show their scores as **Former judge #N**. N is the judge's record number in the database, not their judge number in a competition.

## Choose the judges for a competition

1. Go to **Competitions** and edit the competition.
2. On the **Settings** tab, set **Who scores** to **Judges** and click **Save Settings**.
3. In the **Judges** box below the settings, tick each judge who will score this competition.
4. Click **Save Judges**.

If you have no judges yet, the box says so and links to the Judges screen. Untick a judge and click **Save Judges** to take them off. Taking a judge off stops their link working and deletes their draft ballot for this competition. Scores they already submitted stay.

While a judged competition that hasn't closed has no judges, the Competitions, Judges and Voting Controls screens show a warning: "*Competition* is scored by judges but has no judges. Add them before voting starts." The **Choose judges** link goes straight to the Judges box.

![The Judges box on a competition's Settings tab](images/judges-competition-panel.png)

### Judge numbers

Each judge chosen for a competition gets a number: Judge 1, Judge 2 and so on, in the order you chose them. A judge keeps their number while others are added or taken off. A new judge gets one more than the highest number in use, so if you take off the judge with the highest number, the next judge you add gets that number. A judge taken off and chosen again gets a new number.

The numbers matter only when judges score live. The room sees judges by number, never by name.

## Send judges their links

Each chosen judge has their own link to the competition's voting page. One link covers every category. The **Judges** box lists each judge with:

- **Link**: click the box to select the link, then copy it if you'd rather send it yourself or open it on a judge's phone on the night.
- **Last sent**: when the plugin last emailed the link, or **Never**.

To email links:

- Click **Send link** beside one judge, or
- Click **Send link to all judges**, or
- On the **Competitions** list, use the **Email Judges** link under the competition's title. It shows only while the competition has judges, isn't archived and hasn't closed.

Sending again sends the same link. A judge's link changes only if you take them off and choose them again. The email uses the **Judge link** template on **Competitions → Email Templates** (see [Emails](emails.md)). It always sends: it isn't a notification you can switch off.

## What a judge sees

The judge opens their link. The page is headed with the competition's title and "Judging", and shows "Judge: *their name*". They see each image with its number and nothing about who entered it. Judges never need the voting password.

- **Before a category opens**, the page says "Scoring isn't open yet." with a **Check again** button.
- **When a category opens**, the page shows its images with a score picker under each, using the competition's **Score Matrix**. The judge must score every image before they can submit.
- **When several categories are open**, the judge scores one at a time. The page says "After *Colour*, you'll score *Mono* on this same link." After they submit one, it says "Thank you, your scores for *Colour* have been recorded. Now score *Mono*."
- **When they've scored every open category**, the page says "Thank you! Your scores for this category have already been recorded."

### Full screen

A judge can tap or click any image to open it full screen. There they can score it, write its critique if the competition asks for them, and move to the previous or next image with the arrow buttons, the left and right arrow keys or a swipe. The full-screen view shows how many images they've scored, such as "12 of 40 scored". Scores given there and on the grid are the same ballot. This works whatever the **Click image to zoom on voting form** setting says.

### Scores are saved as they work

A judge's scores and critiques are saved to a **draft ballot** about a second after each change. The page says "Your scores are saved as you go. You can stop and open your link again later, on any device." While saving it shows "Saving…", then "Saved". If the connection drops it says "Not saved, check your connection" and tries again every 10 seconds.

A draft counts for nothing until the judge submits it. Only the judge sees what's in it. You see only how many images they've scored.

### Submitting

When every image has a score, the judge clicks **Submit Scores**. The page says "Thank you, your scores have been recorded." Once submitted, the judge can't change their scores or critiques for that category.

The plugin refuses a submission, and keeps the draft, when:

| What happened | What the judge is told |
|---|---|
| Some images have no score | "You must score every image. You have scored 38 of 40 images." |
| The judge changed scores or critiques on another device after opening this page | "Your scores weren't submitted. You changed these on another device after opening this page: #4, #7. The latest scores are shown now. Check them, then submit again." |
| A critique is too long | "A critique can be up to 1,000 characters long. Shorten the critique of: #12." |
| You closed voting in the category | "Voting is not open for this category." |
| They already submitted this category | "Thank you! Your scores for this category have already been recorded." |

The "another device" check stops an older page, such as one left open on a laptop, from overwriting scores the judge has since changed on their phone.

## Check progress on Voting Controls

While a category of a judged competition is open, **Voting Controls** has a **Judges** box. It lists each judge with one of:

- **Scored**: they've submitted this category.
- **Draft: 32 of 40 scored**: they've scored 32 images in their draft but haven't submitted.

The box never shows the scores. It doesn't refresh itself, so reload the page to update it.

Check it before you click **Close Voting**. Closing voting doesn't wait for judges. A draft that hasn't been submitted when voting closes doesn't count, and the judge can't submit it afterwards.

![The Judges box on Voting Controls while voting is open](images/judges-voting-progress.png)

## Judges score live

Turn on **Judges score live** to judge in front of an audience. One category is judged at a time and the slideshow leads. Each judge's phone shows the image on screen. The slideshow waits until every judge has scored it, then shows its total score.

To set it up:

1. On the competition's **Settings** tab, set **Who scores** to **Judges** and tick **Judges score live**. Click **Save Settings**.
2. Choose the judges and click **Save Judges**. You can't open voting in a live-judged competition until it has judges, and you can't add, take off or delete judges while one of its categories is open.
3. Send each judge their link, or open it on their phone.

On the night:

1. Each judge opens their link on their phone. It says "You're Judge 2" and "Waiting for the slideshow".
2. On **Voting Controls**, click **Open Voting** for the category.
3. Under **Judge Live**, set **Show each total for:** in seconds, then click **Start Slideshow**.
4. Each image appears on screen and on every judge's phone. Judges tap a score. The room sees a tick against each judge number that has scored, such as "✓ Judge 1", never names or scores.
5. Once every judge has scored, the screen shows the **Total score** for the time you set, then moves on. At 0 seconds it waits for you to press Space.
6. Once every judge has scored the last image, "That was the last image. Press Escape to finish." replaces the judge numbers at the bottom of the screen. Press Escape.
7. Click **Close Voting**. This makes the judges' scores final. There is nothing for judges to submit.

```mermaid
flowchart TD
    A[Open Voting] --> B[Start Slideshow]
    B --> C[Image on screen and on phones]
    C --> D{Every judge scored?}
    D -- No --> C
    D -- Yes --> E[Total score shown]
    E --> F{Last image?}
    F -- No --> C
    F -- Yes --> G[Press Escape]
    G --> H[Close Voting]
    H --> I{Every image has every judge's score?}
    I -- No --> J[Refused: start the slideshow again to carry on]
    J --> B
    I -- Yes --> K[Scores final]
```

While the slideshow runs, the Voting Controls **Judges** box lists "Judge 1: *name*" with "3 of 40 scored". It updates when the slideshow stops.

### Good to know: live judging

- A judge can change their score while the image is on screen. Once the slideshow is moving on, their phone says "Too late to change #4. Your score for it is still 7." A score can be changed but not cleared.
- If you stop the slideshow part way, phones go back to "Waiting for the slideshow". **Start Slideshow** again starts from the first image still missing a score.
- **Close Voting** is refused while any image lacks a score from any judge: "Voting can't close: 3 images still need a score from every judge. Start the slideshow to carry on from the first one, or reset the category."
- Only one slideshow can lead the judges. Starting it in another window or on another computer stops the first one.
- If a category already has final scores, such as after a reset that kept the votes, **Start Slideshow** is refused. Close voting to keep them, or reset the category and clear its votes to judge it again.
- If the competition's close date passes while a category is still being judged live, closing finalises the scores if every image has them. If any are missing, move the close date into the future and finish on Voting Controls.
- Phones check every two seconds. A phone that loses its connection says "No connection. Trying again…".

## Judges write critiques

Turn on **Judges write critiques** to let each judge write about an image while scoring it.

1. On the competition's **Settings** tab, with **Who scores** set to **Judges**, tick **Judges write critiques**.
2. Click **Save Settings**.

Each image on the judge's page then has a box labelled "Critique of image 7 (optional)". The judge can write in some, all or none of them. A critique can be up to 1,000 characters. Under each box a count shows, for example, "250 of 1,000 characters", and says how many too many when it's over. By the submit button the page shows how many they've written, such as "12 of 40 written". Critiques are saved to the draft as the judge types, like the scores, and are submitted with them.

### Who sees critiques, and when

| Who | Where | When |
|---|---|---|
| The entrant | Their member page, and the **Detailed results** email under "What the judges wrote:" | Once results are published |
| The room | The **Critique** slideshow, beside the image | Whenever you play it, after the judges have submitted |
| You | **Results** → **View Details** for the image, with the judge's name | Once the judge has submitted |

The entrant and the room never see which judge wrote what. Critiques don't appear on the public results page. Draft critiques are never shown.

### The Critique slideshow

On Voting Controls, the **Critique** step's **Start Critique** button, and the **Critique** button for each category once the competition is complete, play the Critique slideshow. In a competition whose judges write critiques, each image's critiques appear in a panel beside it. The text is as large as fits. An image with no critiques gets the whole screen.

When the critiques are too long for the panel, use the keyboard or a presentation remote:

- **Down arrow** or **Page Down** moves the critiques on by most of a screenful.
- **Up arrow** or **Page Up** moves them back.
- **Right** and **Left arrow** move to the next and previous image. **Space** pauses, or moves on when the duration is 0. **Escape** stops the slideshow.

### Edit or remove a critique

1. Go to **Competitions → Results** and choose the competition.
2. Click **View Details** beside the image.
3. Under **Critiques**, each critique is in a box labelled with the judge, such as "Judge: Mary Smith".
4. Change the text and click **Save**, or click **Remove** and confirm "Remove this critique for good?".

Saving an empty box removes the critique. An edited critique shows "Edited" with the date. The entrant isn't told. The original text isn't kept. Each edit or removal is logged on **Competitions → Logs** as, for example, "A judge's critique of image #7 in Colour was edited." The log doesn't record the text or which judge wrote it.

## Settings

These are on the competition's **Settings** tab and, as defaults for new competitions, on its competition type. **Judges score live** and **Judges write critiques** show only while **Who scores** is **Judges**.

| Setting | What it does | When it locks |
|---|---|---|
| **Who scores** → **Judges** | Only the competition's chosen judges score it. Members can't vote. | Once any votes are cast. Reset the votes to change it. |
| **Judges score live** | The slideshow leads the judges, one image at a time, and shows each total. | Once voting has started in any category, until the competition is reset. |
| **Judges write critiques** | Judges can write about each image as they score it. | Once voting has started or there are any votes, until the competition is reset and its votes are cleared. |
| **Score Matrix** | The scores a judge can give, such as 20, 19, 18. | See [Competition types](competition-types.md). |

**Judges score live** can't be on with **Let several categories take votes at once**, or with **Judges write critiques**. Saving either pair is refused.

## Good to know

- A judge isn't a member. Judges get none of the member emails, and a person can be both a member and a judge with the same email address.
- In a judged competition you can open a category's voting without playing the preview first. You can still play the preview: it doesn't move the category on.
- If you open voting without choosing any judges, nobody can score. Only live judging refuses to open without judges.
- A judge's link only works while they're chosen for the competition. A link for a judge you've taken off shows "Judges are scoring this competition." and nothing else.
- Public results pages and the results email show only each image's total and position. You still see each judge's scores on the Results screen.
- Resetting a category and clearing its votes also clears the judges' drafts for it.
- Changing who judges is refused while a live-judged category is open: "*Competition* is being judged live, and its slideshow waits for every judge, so they can't be added, taken off or deleted. Close voting in the category first, or reset it." This applies to deleting a judge on the Judges screen, and to a privacy erasure request (see [Privacy](privacy.md)).
- What the plugin holds about judges, and how to export or erase it, is on [Privacy](privacy.md).

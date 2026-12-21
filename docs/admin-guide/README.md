# Photo Competition Manager: admin guide

Photo Competition Manager runs a photography club's competitions inside WordPress. Members upload their images through a private link, members or outside judges score them, and the plugin ranks each category by grade and publishes the results. It also runs the slideshows for club night, sends the emails, and keeps a record of every past competition. Members never log in to WordPress: everything they do goes through links the plugin emails them.

## Who this guide is for

This guide is for the committee members who set up and run competitions in the WordPress dashboard (wp-admin). You don't need to know anything about code. You do need an account that can see the **Competitions** menu: on a new install that's Administrators and Editors.

The words in **bold** are the labels you see on screen. Where the guide uses a term with a fixed meaning, such as *entry*, *entrant* or *grade*, it means the same thing on every page.

## The pages in this guide

| Page | What it covers |
| --- | --- |
| [Getting started](getting-started.md) | Installing, the Setup Wizard, the shortcodes, the Settings screen and a checklist for your first competition. |
| [Members](members.md) | Adding and importing members, grades, types, deactivating and deleting members. |
| [Competition types](competition-types.md) | The kinds of competition you run, with their categories, upload limits, voting and slideshow settings. |
| [Running a competition](running-a-competition.md) | Creating a competition, uploads, finalising entries, Voting Controls on the night, awards and closing. |
| [Judges](judges.md) | Outside judges, their links, saved scores, live judging and written critiques. |
| [Interclub competitions](interclub.md) | Competitions where the entrants are clubs, with panels, photographers and substitutes. |
| [Results](results.md) | Publishing results, who can see them, share links, the Results screen and corrections. |
| [Emails](emails.md) | Every email the plugin sends, editing the templates, and sending to many members. |
| [Privacy](privacy.md) | Members' personal data, exports and erasure, and how long logs are kept. |
| [Troubleshooting](troubleshooting.md) | Common problems and messages, why they happen and what to do. |

## Where things are

Everything is under the **Competitions** menu in the dashboard:

- **Competitions**: the list of competitions, with an **Open** label on the one running now, and the form to create one.
- **Setup Wizard**: creates the public pages the plugin needs.
- **Members**, **Send newsletter**, **Judges**: the people.
- **Submissions**, **Finalise Entries**, **Voting Controls**, **Results**, **Awards**: running a competition. **Awards** only appears once a competition gives awards.
- **Logs**, **Settings**, **Competition Types**, **Export**, **Email Templates**: setting up and keeping records.

Every one of these pages except Voting Controls shows one line at the top saying where the open competition is, for example "Spring Open, step 3 of 7: Close uploads". Its button goes to the page that does that step: **Go to Competitions** for the upload emails, **Finalise Entries** when the entries must be finalised, and **Go to Voting Controls** for closing uploads, the voting and publishing the results. There's no button on the page that does the step itself, and none for the voting step when no category has entries. With no competition open, the line names the next scheduled competition, if there is one, and the day its uploads open. With more than one open, there's no line. Voting Controls shows all seven steps instead; see [The competition's steps](running-a-competition.md#the-competitions-steps).

**Hide** on the line, or on the steps on Voting Controls, hides both for you only. Click **Show** on Voting Controls to bring them back.

## A competition's life

Only one competition is open at a time. It moves through these phases:

| Phase | What it means |
| --- | --- |
| Scheduled | Created, but its open date hasn't come yet. |
| Accepting uploads | Open. Entrants can upload, change and delete their images. |
| Uploads closed | You pressed **Close Uploads**. Nobody can add or change images. Voting happens in this phase. |
| Results published | You pressed **Publish Results**. |
| Closed | Its close date has passed, or you pressed **Close Competition**. |
| Archived | You pressed **Archive**. It's kept, but out of the way. |

The screens don't show these names: you see them as the buttons and badges on the **Competitions** list and **Voting Controls**.

On the night, each category goes through its own steps on **Voting Controls**. The diagram shows the whole journey.

```mermaid
flowchart TD
    A["Create the competition<br/>(Scheduled)"] -->|"open date arrives"| B["Accepting uploads"]
    B -->|"Close Uploads"| C["Uploads closed"]
    C -->|"optional"| F["Finalise entries<br/>(fixes the run order)"]
    C --> V{"Voting Controls:<br/>one category at a time,<br/>or several at once?"}
    F --> V

    V -->|"one at a time"| P["Preview Slideshow<br/>(optional; judged competitions<br/>can open voting without it)"]
    P --> O["Open Voting"]
    O --> S["Show Slideshow (optional),<br/>or Judge Live when judges score live"]
    S --> X["Close Voting"]
    X --> K["Critique"]
    K -->|"next category"| P
    K -->|"every category done"| R

    V -->|"several at once"| OA["Open Voting<br/>in every category"]
    OA --> XA["Close Voting<br/>in every category"]
    XA --> KA["Critique each category,<br/>in any order"]
    KA --> R

    R["All Categories Complete<br/>(Show scores is optional)"] -->|"Publish Results"| PR["Results published"]
    PR -->|"Close Competition,<br/>or the close date passes"| CL["Closed"]
    CL -->|"Archive"| AR["Archived"]
```

![Voting Controls part-way through a category of a judged competition](images/voting-controls-steps.png)

The details of each step are in [Running a competition](running-a-competition.md). Judged and live-judged competitions are in [Judges](judges.md). Publishing and correcting results is in [Results](results.md).

## Good to know

- Uploads don't close by themselves. Members can upload until you press **Close Uploads** or the competition's close date passes.
- A competition closes at the very start of its close date. If your competition night is the 14th, set the close date to the 15th or later.
- Voting can't open until uploads are closed.
- Once voting has started in a category, its entries are fixed until you reset that category.
- If a competition gives awards, you must give every award on the **Awards** page before you can publish its results.
- A competition can close without its results being published. Its results are then recorded when they're first needed, and you can publish them later from the **Results** screen.
- Archiving hides a competition from the **Past competitions** page and the default results pages. **Restore** brings it back.

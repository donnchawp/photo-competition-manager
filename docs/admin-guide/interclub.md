# Interclub competitions

An interclub competition is one where the entrants are clubs, not individual photographers. Each club is a member of your site with its own email address, and it uploads like any other member. In each category a club enters a panel of images, naming the photographer of every image, and can add substitutes in case one is disqualified. The results rank each image as usual and also rank the clubs within each grade. This page covers setting up an interclub type, adding clubs, managing panels and substitutes, and how the results work.

Whether a competition is interclub comes from its [competition type](competition-types.md). You can't switch it on for one competition.

## Set up an interclub type

1. Go to **Competitions → Competition Types** and click **Add Competition Type**.
2. Enter a **Name**, such as Interclub.
3. Under **Categories**, add each category. The **Upload Quota** is the number of images in each club's panel.
4. Under **Voting Configuration**, choose **Who scores**. Interclub competitions are often judged; see [Judges](judges.md).
5. Under **Interclub**, tick **Entrants are clubs** and fill in the other two settings (below).
6. Under **Grade Names**, untick the grades the competition doesn't use, and rename the ones it does if you like, such as Cup and Shield. A club's grade decides which clubs it's ranked against.
7. Click **Add Competition Type**.

| Setting | What it does | When it locks |
|---|---|---|
| Entrants are clubs | Makes the type's entrants clubs, each entering a panel in each category. | Once any competition uses the type, archived ones included. |
| Substitutes per panel | How many extra images a club can upload in each category to replace a disqualified one. 0 for none. | Never on the type. Each competition keeps the number it was created with. |
| Most images per photographer in a panel | The most images one photographer can have in a club's panel. 0 for no limit. Substitutes don't count. | Never on the type. Each competition keeps the number it was created with. |

A new competition copies these settings from its type. The competition's own **Settings** tab has no Interclub section, so to change them for a competition that has no entries yet, edit the type and then switch the competition to another type and back (see [Change a competition's type](competition-types.md#change-a-competitions-type)). Once it has entries, they're fixed.

## Add clubs

A club is a member whose type is the interclub type. A member has one type, so the same email address can't be both a person's and a club's. Use an address only the club uses.

1. Go to **Competitions → Members** and add each club as a member: its name, an email address, and the grade it enters (such as Cup or Shield).
2. Set the member's type to the interclub type. See [Members](members.md).

You can also add a club straight from a competition:

1. Edit the competition and open its **Entrants** tab.
2. Under **Who may enter**, choose **Selected entrants only** and click **Save Entry Setting**.
3. Under **Add a new club and enter it**, fill in **Name**, **Email** and **Grade**, then click **Add and Enter**.

To enter clubs you've already added, pick them under **Add clubs** and click **Add Clubs**. Hold Ctrl (Cmd on a Mac) to choose several.

Clubs can also sign themselves up: tick **Let clubs register on the registration page** on the Entrants tab and put the `[competition_registration]` shortcode on a page. A sign-up is refused if its address belongs to a member who isn't a club, or if a club's address is used for an individual competition. See [Running a competition](running-a-competition.md).

## How clubs upload

A club opens its upload link like any member. For each image the upload page asks for:

- the category
- **Photographer:** the name of whoever took it (required)
- **This is a substitute**, shown only when the competition takes substitutes

The upload is refused if the panel is already full, the club already has all its substitutes, or the photographer already has as many images in the panel as the limit allows. Only images entered in the panel count towards the quota and the photographer limit. Substitutes don't. Photographer names that differ only in capitals or surrounding spaces count as the same photographer.

To upload for a club, go to **Competitions → Submissions**, choose the competition, and use **Upload Image for Member**. It has the same **Photographer** field and **This is a substitute** box.

## Image numbers

In an individual competition, a member has one number for all their images. In an interclub competition, every image gets its own number within its category, so voters can't tell which images came from the same club. A new image takes a random place among its category's numbers. **Regenerate Random Numbers** on the Submissions screen shuffles each category again. It's refused once voting has started, while any votes exist, or while entries are finalised.

## Entry fees

A competition for selected entrants can charge a fee on its **Entrants** tab. Each club pays once. If you tick **Leave unpaid entrants' images out of judging**, a club still marked Unpaid when you finalise entries loses its whole panel in every category and drops out of the club standings. See [Competition types](competition-types.md#the-competitions-entrants-tab) for the fee settings and when they lock.

## Disqualify entries and promote substitutes

Each entry has a status: **Entered**, **Substitute** or **Disqualified**. Only entered images are voted on, judged and ranked. A disqualified image leaves the ballot and the results, and its votes stay but no longer count. The club still sees it on its upload page.

To change a status:

1. Go to **Competitions → Submissions**.
2. Choose the competition, then the club.
3. In the **Status** column, click the button you need: **Disqualify**, **Promote** (a substitute to entered), **Make substitute**, **Reinstate** or **Reinstate as substitute**.

```mermaid
stateDiagram-v2
    Entered --> Disqualified: Disqualify
    Substitute --> Disqualified: Disqualify
    Substitute --> Entered: Promote
    Entered --> Substitute: Make substitute
    Disqualified --> Entered: Reinstate
    Disqualified --> Substitute: Reinstate as substitute
```

The rules:

- You can disqualify an entry any time until the results are recorded, even after its category has votes. Hiding the results allows it again until the competition closes. After the competition has closed, move its close date into the future first.
- Every other change puts an entry on the ballot or beside it. It's only allowed before the category's voting starts, while the category has no votes, and only if the panel still fits: no more entered images than the quota, no more substitutes than allowed, and no photographer over the limit.
- Disqualify first, then promote. Promoting a substitute while the panel is full is refused.
- Once entries are finalised, no entry can be made a substitute. A substitute promoted after finalising goes at the end of the run order. An entry you reinstate keeps its old position.
- An entry from a club left out as unpaid at finalising can't be promoted or reinstated. Undo finalising to include it.

Only buttons that the competition's phase allows are shown. A button can still be refused if it would break the panel's rules, and the message says why.

Disqualifying a whole club is your decision, not the plugin's. Disqualify each of its entries if you need to.

## Correct a photographer's name

On the Submissions screen, the **Photographer** column has a box and a **Save** button for each image. You can correct or clear a name at any time, even after results are recorded, because results read the name from the entry. A name you change here isn't checked against the photographer limit.

## Results

Each image is ranked within its category and grade, as in any competition. Interclub results add:

- **Names:** the results page, the top three and each club's results email show each image as "Photographer — Club". The **Results** screen shows separate **Photographer** and **Club** columns.
- **Club standings:** the **Results** screen and the results page have a **Club results** section with a table for each grade. Each table shows the club's **Place**, each panel's total with its place in brackets, and the club's **Total**.
- **Results email:** each club's email shows its own panels and its overall place, out of the clubs in its grade.
- **Score slideshow:** each image shows its club's name, never the photographer.

How clubs are ranked:

1. A panel's total is the sum of its entered images' total scores.
2. A club's total is the sum of its panels.
3. Panels and clubs are ranked within each grade with shared places for ties, with no place skipped (1, 1, 2).
4. A club needs a panel in every category that any club in its grade entered to get a total and a place. A club that skipped one is listed after the placed clubs with "—", and its other panels are still ranked.

The standings come from the recorded results once they're recorded, so later changes, such as deleting a club, don't move anyone. Clubs with no grade, and clubs deleted since, are left out.

A results page with names hidden (the `hide_names="1"` shortcode option) leaves out the photographers, the clubs and the club standings.

## What judges never see

Judges and voters see only images and their numbers. They never see:

- the photographer's name
- the club's name
- which images belong to the same club, since every image has its own number

During live judging the room sees which judges have scored, by number, but not their scores or whose image it is. The score slideshow names the club only after voting has closed in every category.

## Good to know

- **Entrants are clubs** locks as soon as one competition uses the type, even an archived one. To run competitions the other way, make a new type.
- A club's email address can't also belong to a person. Each address is one member.
- The quota on a category is the panel size. Substitutes are on top of it.
- Substitutes and disqualified images don't count towards the photographer limit. Only entered images do.
- Changing substitutes or the photographer limit on the type doesn't change competitions already created.
- A club that misses a category gets no overall place in its grade, even if its other panels score well.
- The plugin doesn't take payment and doesn't disqualify non-payers on its own. Leaving unpaid clubs out only happens if you tick the box and then finalise entries.
- A photographer's name can't be found by a personal data request made with an email address. It's part of the club's data export, and goes when the club or the entry is deleted. See [Privacy](privacy.md).

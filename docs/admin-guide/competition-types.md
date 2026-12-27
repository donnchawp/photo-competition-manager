# Competition types and competition settings

A competition type is a kind of competition your club runs, such as Individual, Juniors or an interclub cup. It holds the categories, upload limits, voting and slideshow settings that each new competition of that type starts with, plus its own names for the club's grades and which grades it uses. When you create a competition it takes a copy of its type's settings. After that you change the competition itself on its **Settings** tab, and editing the type only affects competitions you create later. This page covers the **Competition Types** screen, every field on the type form and on a competition's Settings and Entrants tabs, and when each setting locks.

Every site has at least one type. A new site, or one upgraded from before types existed, starts with one called Individual. If you only run one kind of competition you never have to choose a type, and you can skip straight to [Running a competition](running-a-competition.md).

## The Competition Types screen

Go to **Competitions → Competition Types**. The table lists each type's **Name** and **Categories**, with **Edit** and **Delete** links. **Delete** is missing when the club has only one type.

### Add a type

1. Go to **Competitions → Competition Types**.
2. Click **Add Competition Type**.
3. Enter a **Name**. Each type needs a name that no other type has.
4. Fill in the sections described in [The type form](#the-type-form) below.
5. Under **Grade Names**, tick **Used by this type** for at least one grade.
6. Click **Add Competition Type**.

If something is wrong, such as a missing name or no grade ticked, the form comes back with what you typed and an error at the top.

Once a club has more than one type, every member needs one. See [Members](members.md) for how to set a member's type.

### Edit a type

1. Go to **Competitions → Competition Types** and click **Edit** beside the type.
2. Change what you need.
3. Click **Update Competition Type**.

Changes to categories, upload limits, voting, slideshow and interclub settings only affect competitions created afterwards. Changes to **Grade Names** and **Used by this type** apply straight away to every competition of the type, past ones included (see [Good to know](#good-to-know)).

### Delete a type

1. Go to **Competitions → Competition Types** and click **Delete** beside the type.
2. Click **Delete Competition Type** to confirm.

You can't delete a type while any competition uses it, archived competitions included, and you can't delete the club's last type. Members tagged with the deleted type lose their tag. If only one type is left afterwards, every member without a type gets that one.

## The type form

The type form has these sections, in this order: **Name**, **Categories**, **Upload Constraints**, **Voting Configuration**, **Slideshow**, **Interclub** and **Grade Names**.

### Categories

Each category row has a **Label**, a **Slug** and an **Upload Quota**. Click **Add Category** for another row and **Remove** to take one out. A type needs at least one category.

| Setting | What it does | When it locks |
|---|---|---|
| Label | The name members and voters see, such as Colour or Mono. | Never on the type. |
| Slug | The short name used in file folders and addresses, such as `colour`. You type it yourself; it isn't made from the label. | Never on the type. |
| Upload Quota | How many images each member can enter in the category, from 1 to 10. In an interclub competition it's the size of each club's panel. | Never on the type. |

### Upload Constraints

| Setting | What it does | When it locks |
|---|---|---|
| Max File Size (MB) | The largest file a member can upload, from 1 to 50 MB. If the web server's own limit is lower, the server's limit wins. | Never. |
| Resize entries to fit width (pixels) | Images wider than this are scaled down for voting and the slideshow, from 800 to 5000. The original is kept separately. | Never. |
| Resize entries to fit height (pixels) | The same for height. | Never. |

Images aren't refused for being too big in pixels, only in file size.

### Voting Configuration

| Setting | What it does | When it locks |
|---|---|---|
| Who scores | **Members, with the voting password**: anyone with the club's password types their name and votes. **Members, with emailed links**: each member gets a private voting link by email. **Judges**: only the judges you choose for the competition score it. See [Judges](judges.md). | Never on the type. See the competition rules below. |
| Let several categories take votes at once | Off: voting opens in one category at a time. On: voting opens in every category together, and members get one email covering them all. Meant for members voting from home over several days. | Never on the type. |
| Judges score live | Only shown when **Who scores** is **Judges**. For judging in front of an audience: the slideshow waits until every judge has scored the image on screen, then shows its total. | Never on the type. |
| Judges write critiques | Only shown when **Who scores** is **Judges**. Each judge can write about an image while scoring it. The entrant reads it with their results, and the Critique slideshow shows it, without the judge's name. | Never on the type. |
| Voting password | Members voting with the password need it. With emailed links, members need it too, as a check that they're in the room where it's shown. Leave blank for no password. Judges never need it. Not case-sensitive. | Never. |
| Click image to zoom on voting form | Lets members voting one category at a time open an image full size in a new tab. Judges, and members when several categories take votes at once, can always open images full screen. | Never. |
| Score Matrix (comma-separated) | The scores a voter can give, such as `9, 8, 7, 6, 5`. If you leave it blank or type no numbers, it goes back to 9, 8, 7, 6, 5. | Never (see Good to know). |
| Give awards | After scoring, the judges pick the winner of each award in each category and grade, and you enter their picks on the Awards page. Results can't be published until every award is given. See [Results](results.md). | Never on the type. |
| Awards | The list of award names, up to 10, each up to 40 characters. Click **Add Award** to add one, the arrows to reorder, **Remove** to delete. An award with a blank name is removed. New lists start as Gold, Silver, Bronze, Honourable Mention 1 and Honourable Mention 2. | Never on the type. |

### Slideshow

| Setting | What it does | When it locks |
|---|---|---|
| Progress Meter Style | How the slideshow shows time left on each image: **Bar**, **Thin Line**, **Dots** or **Radial**. | Never. |
| Preview Duration | Seconds per image in the preview slideshow, 0 to 120. 0 means you move on by hand. | Never. |
| Voting Slideshow Duration | Seconds per image in the voting slideshow, 0 to 120. | Never. |
| Critique Duration | Seconds per image in the critique slideshow, 0 to 120. | Never. |

The three durations are only on the type form. A competition keeps the values its type had when it was created, and **Voting Controls** fills them into the seconds box beside each slideshow button. You can change the number there before you start a slideshow.

### Interclub

| Setting | What it does | When it locks |
|---|---|---|
| Entrants are clubs | Each entrant is a club entering a panel of images in each category, naming each image's photographer. | Once any competition, archived or not, uses the type. |
| Substitutes per panel | Extra images a club can upload to replace a disqualified one. 0 for none. | Never on the type. |
| Most images per photographer in a panel | 0 for no limit. Substitutes don't count. | Never on the type. |

See [Interclub competitions](interclub.md) for how these work.

### Grade Names

One row for each of the club's grades. The club's grades themselves are set in **Competitions → Settings** (see [Members](members.md)).

| Setting | What it does | When it locks |
|---|---|---|
| Name box | What this type calls the grade, such as Cup for Advanced. Leave it blank to use the club's name. Members and the public see this name everywhere; admin screens show both, as "Cup (Advanced)". | Never. Applies at once to every competition of the type. |
| Used by this type | Untick a grade the type doesn't use. Members in that grade get no upload links for this type's competitions and the upload page tells them why. At least one grade must stay ticked. | Never. Applies at once to every competition of the type. |

## What a new competition copies

When you create a competition, it copies from its type:

- the categories and their quotas
- the upload constraints
- every voting setting: who scores, several categories, judges score live, judges write critiques, the voting password, click image to zoom, the score matrix, give awards and the award list
- the slideshow's progress meter and the three durations
- the interclub settings

It also copies the club's **Upload Page URL** and **Voting Page URL** from **Competitions → Settings**.

It doesn't copy:

- **Grade Names** and **Used by this type**. The competition reads these from its type every time, so changing them changes every competition of the type.
- Who may enter, the entry fee and registration. Every new competition starts open to everyone in its type, with no fee and registration off. You set these on the competition's **Entrants** tab.

## Change a competition's type

You choose the type when you create a competition. With only one type there's no **Type** field. To change it later:

1. Go to **Competitions**, click **Edit** on the competition and stay on the **General** tab.
2. Choose another **Type**.
3. Click **Update Competition**.

This replaces the competition's categories and everything on its **Settings** tab with the new type's, including any voting password, quotas and voting UI type you set on the competition. It keeps the competition's page URLs. Once the competition has any entries, the type can't change and the General tab shows it as plain text.

## The competition's Settings tab

Go to **Competitions**, click **Edit** on a competition and open the **Settings** tab. It holds the competition's own copy of its type's settings. Change them here to affect only this competition, then click **Save Settings**.

Once the competition has entries, a warning appears at the top: "This competition has entries. Changing its settings now can disrupt it." Once its entries are finalised, the warning offers **Undo finalising** while that's still allowed. These warnings don't stop you saving.

The Settings tab has the same **Categories**, **Upload Constraints** and **Voting Configuration** fields as the type form, with three differences:

- It adds **Voting UI Type**: **Horizontal Score Buttons** or **Dropdown**, the layout voters use to pick a score.
- Its **Slideshow** section has only **Progress Meter Style**. The durations aren't here.
- It has no **Interclub** or **Grade Names** sections. A competition's interclub settings come from its type and can't be changed on the competition.

It also has a **URLs** section with the **Upload Page URL** and **Voting Page URL** used in emails, and the **Results Share Hash** with its share link. If a URL is blank, the competition uses the one in **Competitions → Settings**. For a judged competition, the judges panel appears below the form; see [Judges](judges.md).

### When competition settings lock

| Setting | Locks when | Why | How to unlock |
|---|---|---|---|
| Type (General tab) | The competition has any entries. | The entries belong to the type's categories and members. | Remove the entries. |
| Who scores | Any votes exist. You can still switch between the two member options, but not to or from **Judges**. | Votes are tied to who cast them: members or judges. | **Reset Voting** on the Competitions screen with **Keep the votes** unticked, or reset on Voting Controls with votes cleared. |
| Let several categories take votes at once | Voting has started in any category. | Voting Controls runs the two modes differently. | Reset the competition. |
| Judges score live | Voting has started in any category. | The slideshow leads live judging from the first image. | Reset the competition. |
| Judges write critiques | Voting has started in any category, or votes are kept after a reset. | Judges' ballots were started with or without critiques. | Reset the competition and clear its votes. |
| Awards (adding or removing) | Any award has been given, or results have been published. You can still rename and reorder them. | Awards given are stored against each award. | Take back the awards given on the Awards page. After publishing they stay locked. |
| Categories, upload constraints, score matrix, password, click to zoom, voting UI type, progress meter, URLs, Give awards | Never. | | |

### Voting settings that can't be combined

| Setting | Can't be combined with | What happens if you try |
|---|---|---|
| Judges score live | Let several categories take votes at once | Saving is refused: judges score live one category at a time. |
| Judges score live | Judges write critiques | Saving is refused: judges scoring live have no time to write. |
| Judges score live, Judges write critiques | Who scores set to either member option | The boxes are hidden and saved as off. |

Everything else combines. For example, judges can score several categories at once, and members can vote with emailed links plus a voting password.

## The competition's Entrants tab

The **Entrants** tab decides who may enter. None of this comes from the type.

| Setting | What it does | When it locks |
|---|---|---|
| Who may enter | **Open to everyone in** *type* (or **Open to all members** with one type): every active member of the type in a grade it uses. **Selected entrants only**: only members you add, or who sign up. Switching to selected entrants adds everyone who has already uploaded. | Once the competition has closed or voting has started in any category. |
| Fee | Shown for selected entrants only. Free text, such as €20. Blank for no fee. Each entrant pays once. | You can change the amount any time, but you can't add or clear a fee while entries are finalised. |
| How to pay | Payment instructions sent to entrants. The plugin doesn't take payment. | Never. |
| Leave unpaid entrants' images out of judging | Shown only when there's a fee. Entrants still marked Unpaid when you finalise entries are left off the ballot, the slideshow and the results, and voting can't start until entries are finalised. | While entries are finalised, and for good once voting starts without finalising. |
| Let people register on the registration page | Lets people sign themselves up as entrants. **Registration closes** sets a date; blank means until uploads close. | Registration always stops when uploads close or voting starts. |

Entrants you add yourself start as Paid. Entrants who sign up start as Unpaid. See [Running a competition](running-a-competition.md) for adding entrants and [Interclub competitions](interclub.md) for clubs.

## Good to know

- Editing a type never changes competitions you've already created, except for grade names and which grades the type uses. Those apply at once to every competition of the type, including past results.
- To give an existing competition its type's new settings, change them on the competition's Settings tab. Or, if it has no entries, switch it to another type and back.
- The slideshow durations only exist on the type. To change them for one competition, type the number into the seconds box on **Voting Controls** before you start the slideshow.
- A type has no **Voting UI Type**. A new competition uses the club's choice under **Competitions → Settings → Voting Form**. Once you save the competition's Settings tab, it keeps whatever **Voting UI Type** was shown and stops following the club's choice.
- Removing a category, changing its slug or changing the score matrix after entries or votes exist isn't refused. Only the warning at the top of the tab tells you. Don't do it once uploads have started.
- Numbers outside a field's range are quietly brought into range when you save, and a blank number goes back to its default.
- **Who scores** can switch between the voting password and emailed links even while voting is under way.
- Leaving a grade out of a type stops new entries from members in it. Their existing entries and results still show.
- **Entrants are clubs** can't change once a competition uses the type, even an archived one. To run the other kind of competition, make a new type.
- A competition's interclub settings (substitutes and the photographer limit) can only change by changing its type before it has entries.
- **Delete** on a type only appears when the club has more than one type, and is refused while any competition uses the type.

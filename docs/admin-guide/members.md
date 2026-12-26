# Members

The Members screen (**Competitions → Members**) is the club's list of everyone who can enter competitions. Each member has a name, an email address, one grade from the club's list and, when the club runs more than one [competition type](competition-types.md), one type. Members never log in: they get their upload links, voting links and results by email. In an [interclub competition](interclub.md) each club is a member too, with its own email address. This page covers adding and changing members, grades, types, deactivating and deleting, CSV import, sign-up for competitions with selected entrants, the member page and newsletter emails.

![The Members screen with filters, bulk actions and the member list](images/members-list.png)

## What's on the screen

From top to bottom:

- **Upload bar.** While there's a current competition, a bar shows its title, whether uploads are open, and an **Open Uploads** or **Close Uploads** button. If uploads can't reopen (for example, entries are finalised or voting has started), the button is greyed out and hovering over it says why.
- **Filters.** Search by name or email, then filter by status (**Active** / **Inactive**), grade, type (only with several types, including **No type**) and **Newsletter emails: unsubscribed**. **Clear Filters** resets them. When a filter is on, the screen says "Showing X of Y members".
- **The member list**, with **Bulk Actions** above it. Every member is on one page.
- **Add Member** form.
- **Import Members from CSV** form.

Each row has these actions:

| Action | What it does | When it shows |
|---|---|---|
| **Edit** | Opens the member's edit form. | Always. |
| **Delete** | Deletes the member and everything that names them. See [Deleting a member](#deleting-a-member). | Always. |
| **Send Upload Email** | Emails the member their upload link for the current competition straight away. | While there's a current competition and the member is active, has an email address and may enter it. Otherwise it's greyed out. |
| **Upload Link** | Opens the member's own upload page, so you can copy the link and send it yourself. | Same as Send Upload Email. |
| **Send Voting Links** | Emails the member new voting links for every category taking votes. Use it when a member says theirs never arrived. | Only while the current competition's members vote with emailed links, a category is taking votes and the member can still vote in one. |

## Add a member

1. Go to **Competitions → Members** and scroll to **Add Member**.
2. Fill in **Name** and **Email**. Both are required, and no two members can share an email address.
3. Choose a **Grade**. The notes under the list say how each type that differs names or leaves out grades, such as "Juniors doesn't use Advanced."
4. Leave **Active** ticked unless you're adding someone who has already left.
5. Tick **Committee Member** if they should get the results link early (see [Results](results.md)).
6. If the club has several types, choose a **Type**. **None** leaves them without one.
7. Click **Add Member**.

Tell anyone you add that they may get newsletter emails about future competitions, and that they can unsubscribe at any time. The screen reminds you of this: nobody else tells them, as the sign-up page does.

You can also add a member and enter them in one go from a competition's **Entrants** tab, with **Add a new member and enter them** (see [Running a competition](running-a-competition.md)).

## Edit a member

1. Click **Edit** on the member's row.
2. Change what you need, then click **Update Member**.

| Setting | What it does | When it locks |
|---|---|---|
| **Name** | The name shown on results, the member's emails and the Submissions screen. | Never. |
| **Email** | Where every email goes. Must be unique. | Never. |
| **Grade** | The grade the member competes in. Results already recorded keep the grade the member entered in. | Never. |
| **Active** | Untick to deactivate the member. See [Deactivating a member](#deactivating-a-member). | Never. |
| **Committee Member** | Puts the member on the list for **Send to Committee** on the Results screen. | Never. |
| **Show their images in past competitions** | Whether this member's images appear on the past competitions page. Only shown while past competitions are on. | Never. Members can change it themselves on their member page. |
| **Subscribe to newsletter emails** | Untick to stop newsletter emails for this member. Only change it if the member asks you to. | Never. |
| **Type** | The competition type the member belongs to. Only shown when the club has several types. | Never. |

## Grades

The club has one list of grades, such as Beginner, Intermediate and Advanced. Members compete only against others in their grade. Every member has exactly one.

**Change the club's grades**

1. Go to **Competitions → Settings** and find **Grades**.
2. To rename a grade, change its **Label**. Its members stay in it.
3. To add one, click **Add Grade** and type its label.
4. To remove one, click **Remove** next to it.
5. Save the settings.

You can't remove a grade while any member holds it, active or not. The settings aren't saved, and the message names the grade and the members holding it. Move those members to another grade first, for example with the **Update Grade** bulk action.

**Type-specific grade names**

A competition type can show a grade under its own name, such as Cup for Advanced, and can leave out grades it doesn't use. You set both on the type's **Grade Names** section, on **Competitions → Competition Types** (see [Competition types](competition-types.md)). Members and the public see the type's name. Admin screens show both, as "Cup (Advanced)". The member forms always list the club's own grade names, because a member's grade belongs to the club, not to a type.

A member whose grade a type leaves out can't enter that type's competitions. They get no upload links, and the upload page tells them why.

## Member types (type tags)

A member has at most one type. It decides which competitions they can enter, and whether they're a person or a club.

- **With one type**, every member gets it automatically. You never see a Type field.
- **With several types**, every member needs one. The Members screen gains a **Type** column, a type filter and a **Change type to** bulk action, and the member forms gain a **Type** field.

While any active member has no type, every admin screen shows a warning such as "3 active members have no type, so they get no links for competitions open to all." Click **Show them** to list them, then give them a type.

**Give several members a type**

1. Tick the members in the list.
2. Choose **Change type to** from **Bulk Actions**, then choose the type.
3. Click **Apply**.

## Deactivating a member

Deactivate a member who has left the club but whose history you want to keep. Untick **Active** on their edit form, or use the **Deactivate** bulk action.

A deactivated member:

- gets no upload links, voting links, voting opened or results emails, and no newsletters;
- can't upload or vote;
- can't be added as an entrant, and can't sign up for a competition;
- keeps their entries and their place in past results;
- can still ask for a link to their member page and see it.

To bring them back, tick **Active** again or use the **Activate** bulk action.

## Deleting a member

Deleting is permanent. Use it when a member asks to be removed, or for a record added by mistake.

1. Click **Delete** on the member's row.
2. Confirm. The prompt reads "Delete this member, their entries and everything that names them? The votes they cast are kept without their name."

What goes:

- the member's record;
- their entries in every competition, with the images and originals;
- their upload and voting links, settings, and every log entry about them.

What stays:

- votes they cast still count, so no competition's scores change, but they lose the member's name;
- recorded results keep the other entries' positions. A deleted member's entries show as a former member's.

You can delete a member while voting is open. Their entries leave that category's ballot, as a disqualified entry would. For erasure requests through WordPress's own tool, see [Privacy](privacy.md).

## Bulk actions

1. Tick the members you want. The box in the header ticks every member listed, so filter first if you only want some.
2. Choose from **Bulk Actions**:
   - **Activate**
   - **Deactivate**
   - **Update Grade**, then choose the grade
   - **Change type to**, then choose the type (only with several types)
3. Click **Apply**.

There is no bulk delete.

## Import members from a CSV file

Use import to add many members at once, or to update existing ones. A member is matched by email address, deactivated members included. A matching row updates that member; any other row creates a new one.

1. Click **Download sample CSV template** under **Import Members from CSV** for a file in the right shape.
2. Fill it in with a spreadsheet and save it as CSV (`.csv` or `.txt`). Excel's **CSV UTF-8** format works too.
3. Under **CSV File**, choose the file and click **Import Members**.
4. Read the message at the top. It says how many members were added, updated and skipped, and lists the first five problems by row number.

**Columns**

| Column | What to put | If it's blank or missing |
|---|---|---|
| `name` | The member's name. | Row skipped. |
| `email` | A valid email address. | Row skipped. |
| `grade` | One of the club's grades, by its name or its slug, in any case. Use the club's grade name, not a type's name for it. | New member: row skipped ("A new member needs a grade"). Existing member: grade kept. |
| `active` | `1`, `yes`, `true` or `active` for active. Anything else means inactive. | A blank cell makes the member **inactive**. A row that ends before this column makes them **active**. |
| `committee` | `1`, `yes` or `true` for a committee member. | Not on the committee. |
| `type` | One competition type name, as shown on **Competition Types**, in any case. Older files may call this column `types`; that still works. | Existing member: type kept. New member: no type, and the message counts them. |

**Header row.** If the first row has both `name` and `email` in it, it's treated as a header, and the columns can be in any order. Row numbers in messages then count the header as row 1. Without a header, the columns must be in the order above, and the sixth (type) column is only read when the club has several types.

**Rows that are skipped**

- empty rows;
- rows with no name or no email, or an invalid email;
- a grade that isn't one of the club's;
- a type that doesn't exist;
- a row naming several types, separated by semicolons (a member has one type);
- a new member with no grade.

## Sign-up for competitions with selected entrants

A competition is either open to everyone in its type, or for **Selected entrants only**. For a selected-entrants competition you can pick the entrants yourself, let people sign up on a page, or both. Users see "Sign up"; the plugin calls this registration.

**Set it up**

1. Publish a page with the `[competition_registration]` shortcode. The setup wizard doesn't create this page.
2. Open the competition, go to its **Entrants** tab and choose **Selected entrants only** under **Who may enter**. Click **Save Entry Setting**.
3. Under **Registration**, tick **Let people register on the registration page** (in an interclub competition, **Let clubs register on the registration page**).
4. Optionally set **Registration closes**. Leave it blank to take registrations until uploads close.
5. Click **Save Registration**.

The registration page lists every competition taking registrations now, with when uploads open or close and any entry fee.

**What the person does**

```mermaid
flowchart TD
    A[Types email address on the sign-up page] --> B[Page says: check your email]
    B --> C[Gets the Finish signing up email]
    C --> D[Opens the link, within 7 days and before registration closes]
    D --> E{Is the address already a member's?}
    E -- Yes --> F[Sees their name, which they can correct, and their grade, which they can't]
    E -- No --> G[Gives a name and chooses a grade the type uses]
    F --> H{Allowed to enter?}
    H -- No --> I[Page says why. The link still works if you fix the reason in time]
    H -- Yes --> J[Entered. Gets the Registration confirmed email]
    G --> J
    J --> K[Organiser gets the Registration received email]
```

- The sign-up page gives the same answer whatever address is typed, so nobody can use it to check who is a member.
- Each address can ask once every 5 minutes for each competition.
- If your site can't send the email, the page says "The email couldn't be sent. Please try again." They can try again straight away. If it keeps happening, check that your site can send email.
- Nothing counts until they finish from the emailed link.
- A new address becomes a new member, with the competition's type and the grade they chose.
- On the **Entrants** tab, they show as **Registered** rather than **Added by admin**.
- If uploads are open when they finish, the confirmation email holds their upload link. Otherwise their upload link is emailed automatically when uploads open.

**Sign-up is refused when the address belongs to**

- a deactivated member;
- a member with no type;
- a member of a different type, including a person signing up for an interclub competition or a club for an individual one;
- a member whose grade the type doesn't use.

The person sees the reason only on the page their emailed link opens, so only the owner of the address learns it.

**Registration closes** when its close date passes, when uploads close, or when voting starts, whichever comes first. The **Entrants** tab then says "Registration is closed now".

## The member page

The member page (the `[competition_my_entries]` shortcode; the setup wizard creates it as "Member page") lists every image a member has entered, newest first or best position first. Positions and total scores show once each competition's results are published.

- A member types their email address on the page and is emailed the **Your entries link**. The page gives the same answer whether or not the address is a member's.
- Each address can ask once every 5 minutes.
- The link works for 7 days, and only on the site that sent it.
- Deactivated members can ask for a link too.
- While past competitions are on, the page has **Show** / **Hide** for all the member's images and for each image.
- The page always has **On** / **Off** for **Emails about future competitions**.

You can't open a member's page from wp-admin. The upload link email can include a link to it through the `{archive_info}` merge tag (see [Emails](emails.md)).

## Opting out of newsletter emails

Newsletter emails tell members about a competition before it opens. Members call them "emails about future competitions"; admin screens call them "newsletter emails". A member can stop them in any of these ways:

- the **Stop these emails** link at the bottom of every newsletter;
- their mail app's own unsubscribe button, where it shows one;
- **Off** for **Emails about future competitions** on their member page;
- ticking "Don't email me about future competitions" when they sign up.

Stopping newsletters never stops any other email. Upload links, voting links, results and notifications still arrive.

To see who has stopped them, choose **Newsletter emails: unsubscribed** in the filters. Their rows also say "Unsubscribed from newsletter emails". To change it for a member who asks you, tick or untick **Subscribe to newsletter emails** on their edit form.

## Send a newsletter

**Competitions → Send newsletter** emails members about a competition that hasn't opened yet.

1. Choose the competition and click **Show**. Only competitions whose open date is still in the future are listed. The soonest is shown first.
2. Read what the screen tells you:
   - how many members it will go to;
   - any earlier sends ("Already sent on … to … members");
   - a warning if the email has no link to enter (see below);
   - a **Preview** of the email as the first recipient will get it.
3. To change the wording, follow **Change the wording on the Email Templates screen** (the **Newsletter** template).
4. Click **Send to N members**. To send again for the same competition, you must first tick "Send it again. Members who got it before will get it a second time."

You can leave the page once sending starts. Anything left is sent in the background a few minutes later.

**Who gets it:** active members of the competition's type who have an email address, haven't unsubscribed, and (in a selected-entrants competition) aren't already entrants. At send time each member is checked again, so anyone who unsubscribed or entered in the meantime, or everyone if the competition has opened, is skipped.

**The link to enter** depends on the competition:

- open to everyone in its type: a button to the upload page;
- selected entrants with registration open: a **Sign up** button to the registration page;
- selected entrants without registration: no link, and the screen warns you. Turn on registration on the competition's **Entrants** tab if you want members to sign up.

If the page it needs doesn't exist, the screen says so and won't send.

## Good to know

- **Deactivated members' email addresses look odd.** The list shows them as `deactivated-name@example.com.invalid`, so mail to them can't be delivered. Reactivating restores the real address. Searching still finds them.
- **A CSV row that stops before the `active` column reactivates the member.** Importing a file with only name and email makes every matched member active. Include the `active` column if you have deactivated members.
- **A blank `active` cell deactivates.** That's different from a missing column.
- **CSV grades use the club's names, not a type's.** "Cup" won't match if Cup is a type's name for Advanced.
- **New grades are used by every type** until you untick **Used by this type** on a type's **Grade Names**.
- **Changing a member's grade doesn't move recorded results.** Results recorded when published, or after the competition closed, keep the grade the member entered in. A change made while a competition is running, before its results are recorded, puts them in the new grade there. Move members up between competitions.
- **Several types means every member needs one.** A member with no type gets no links for competitions open to everyone, and can't sign up for anything.
- **Sign-up never changes a member's grade or type.** Only you can.
- **An email address belongs to one member.** A person who also runs a club's entries needs a separate address for the club.
- **Send to Committee goes to every active committee member,** whatever their type.

See also: [Running a competition](running-a-competition.md), [Emails](emails.md), [Privacy](privacy.md), [Troubleshooting](troubleshooting.md).

# Getting started

This page takes you from a fresh WordPress site to your first competition. It covers installing the plugin, creating the public pages with the Setup Wizard, what each shortcode does, and every setting on the **Settings** screen. It ends with a checklist that points you to the rest of the guide.

## Before you start

- Your site needs WordPress 6.5 or later and PHP 8.0 or later. Your host can tell you which PHP version you have.
- You need an Administrator account to install the plugin. After that, Administrators and Editors can use the **Competitions** menu.
- Members don't need WordPress accounts. They use links the plugin emails them.

## Install the plugin

1. In the dashboard, go to **Plugins → Add New Plugin** and search for "Photo Competition Manager".
2. Click **Install Now**, then **Activate**.
3. A **Competitions** menu with a camera icon appears in the dashboard.

When the plugin is activated for the first time, it sets up:

| What | Starts as |
| --- | --- |
| Grades | Beginner, Intermediate and Advanced. |
| Competition types | One type, Individual. |
| Categories (in that type) | Colour and Mono, one image each. |
| Scores | 9, 8, 7, 6 and 5. |
| Who scores | Members, with the voting password. |
| Uploads | JPEG images up to 5 MB. |
| Who sees published results | Private: only people with the results share link. |

You can change all of these. Grades and results are on the **Settings** screen, below. The rest belongs to the competition type: see [Competition types](competition-types.md).

## Create the pages with the Setup Wizard

The plugin's public side lives on ordinary WordPress pages, each holding a shortcode. The Setup Wizard creates them for you.

1. Go to **Competitions → Setup Wizard**.
2. Under **Pages to Create**, tick the pages you want. Upload, Voting, Results, Top 3 and Member pages are ticked already; Past Competitions isn't.
3. Change any **Page Title** if you like. Each title must be new: the wizard won't create a page whose title is already used.
4. On the Results page card, **Hide photographer names on results page** is ticked. Leave it ticked to keep names off the public results page.
5. Click **Create Pages**.

The wizard publishes the pages and, for the upload, voting, results and top 3 pages, saves their addresses on the **Settings** screen. Below the form, **Existing Pages** lists every published page that already has one of the plugin's shortcodes, with a link to edit it.

![The Setup Wizard with its default pages ticked](images/setup-wizard.png)

| Card | Default title | Shortcode it adds | Ticked at first |
| --- | --- | --- | --- |
| **Upload Page** | Photo Upload | `[competition_upload]` | Yes |
| **Voting Page** | Vote on Photos | `[competition_voting]` | Yes |
| **Results Page** | Competition Results | `[competition_results hide_names="1"]`, or `[competition_results]` if you untick hiding names | Yes |
| **Top 3 Page** | Top 3 Winners | `[competition_top3]` | Yes |
| **Member Page** | Your Entries | `[competition_my_entries]` | Yes |
| **Past Competitions Page** | Past Competitions | `[competition_archive]` | No |

The wizard doesn't make a sign-up page. If you run competitions that take registrations, publish a page with `[competition_registration]` yourself.

## The shortcodes

You can put any shortcode on a page of your own instead of using the wizard. Use each one on one page only: where the plugin looks for a page, it takes the first it finds.

| Shortcode | What the page does | Options |
| --- | --- | --- |
| `[competition_upload]` | Entrants ask for an upload link by email, then upload, recategorise and delete their images. It always uses the open competition. | None. |
| `[competition_voting]` | Members vote, with the voting password or their emailed link, and judges score with their own links. It always uses the open competition. | None. |
| `[competition_results]` | The full results, ranked within each category and grade. | `competition="slug"` shows one competition instead of the latest with published results. `hide_names="1"` leaves out names; in interclub competitions it also leaves out photographers, clubs and club standings. |
| `[competition_top3]` | The top three in each category and grade. | `competition="slug"`, as above. |
| `[competition_my_entries]` | A member types their email address and is sent a link to a page of every image they've entered. | None. |
| `[competition_archive]` | The past competitions page: every competition with published results, each at its own address. It shows nothing until you choose **Public, with past competitions** in Settings. | `show_names="true"` says who each image is by (names are hidden without it). `columns="4"` sets the number of columns, 1 to 8 (3 by default). |
| `[competition_registration]` | People, or clubs in interclub competitions, sign up for competitions that take registrations. | None. |
| `[competition_slideshow]` | A slideshow of one category, with **Start Slideshow**, **Pause**, **Resume** and **Stop Slideshow** buttons. Escape and the X button stop it too. | `competition="slug"` and `category="slug"`, both required. |

## The Settings screen

**Competitions → Settings** holds the choices that apply to the whole club. Categories, upload limits, voting and slideshow settings aren't here: they belong to each competition type (the blue notice at the top links to them). Click **Save Settings** at the bottom to save any change.

### Grades

| Setting | What it does | When it locks |
| --- | --- | --- |
| **Label** (one row per grade) | The name of a grade. Members compete only against others in the same grade. Renaming a grade renames it in every competition's results, past ones included. | A grade can't be removed while any member holds it. The screen names those members; change their grades first. |
| **Add Grade** | Adds a new grade at the end of the list. | Never. |
| **Remove** | Takes a grade off the list. | See above. You need at least one grade. |

A competition type can give a grade its own name, or leave it out. See [Competition types](competition-types.md).

### Voting Form

| Setting | What it does | When it locks |
| --- | --- | --- |
| **Voting UI Type** | How voters pick a score: **Horizontal Score Buttons** or a **Dropdown**. | Never. Each competition also has its own **Voting UI Type** on its Settings tab, which wins once that tab has been saved. |

### Email Configuration

| Setting | What it does | When it locks |
| --- | --- | --- |
| **From Name** | The sender name on every competition email. Blank uses WordPress's default. | Never. |
| **From Email Address** | The sender address. Blank uses WordPress's default. | Never. |
| **Organiser Email Address** | Where emails meant for the organiser go, such as a new registration. Blank uses the From Email Address. | Never. It must be a valid address or blank. |

### URLs

| Setting | What it does | When it locks |
| --- | --- | --- |
| **Upload Page URL** | The page upload links point to. | Never, but see Good to know. |
| **Voting Page URL** | The page voting emails point to. | Never, but see Good to know. |
| **Results Page URL** | The page with the full results. | Never. |
| **Top 3 Page URL** | The page with the top three. | Never. |

Left blank, each one falls back to the first published page with the matching shortcode. An address whose page isn't published counts as a missing page instead: see [Troubleshooting](troubleshooting.md).

### Results

| Setting | What it does | When it locks |
| --- | --- | --- |
| **Private** | Results and top 3 pages show a competition's results only with its results share link, which members get in the results email. Anyone else is told the results aren't public. | Never. |
| **Public** | Anyone can see published results. | Never. |
| **Public, with past competitions** | As Public, and switches on the past competitions page. | Never. |
| **Show positions and scores** (under **Past competitions**) | Shows each image's position and score on the past competitions page. | Never. |

[Results](results.md) explains publishing and share links.

### Logs

| Setting | What it does | When it locks |
| --- | --- | --- |
| **Keep logs forever** | Never deletes log entries. This is the default. | Never. |
| **Delete log entries older than _N_ months** | Deletes older entries once a day. Many entries name a member and hold their email address. | Never. Must be a whole number, 1 or more. |

See [Privacy](privacy.md) for why you might choose a limit.

## Your first competition: a checklist

1. Run the Setup Wizard, as above, and check the pages it made look right on your site.
2. On **Settings**, set your grades, the email sender and who sees results.
3. On **Competition Types**, check the Individual type's categories, quotas, who scores and the score list. See [Competition types](competition-types.md).
4. Add your members, by hand or from a CSV file, each with a grade. See [Members](members.md).
5. If judges score, add them on **Judges**. See [Judges](judges.md).
6. On **Competitions**, create the competition with a title, open date and close date. See [Running a competition](running-a-competition.md).
7. Once it's open, use **Send Upload Emails** on its row so entrants get their links. See [Emails](emails.md).
8. Before the night, press **Close Uploads**, and optionally finalise the entries.
9. On the night, run each category from **Voting Controls**.
10. Publish the results and email them. See [Results](results.md).
11. Close the competition, or let its close date pass, before the next one opens.

## Good to know

- A competition keeps its own copy of the upload and voting page addresses, taken from Settings when it's created. Changing the URLs in Settings, or running the Setup Wizard again, doesn't change competitions that already exist. Edit those on the competition's Settings tab. The results and top 3 addresses come only from Settings, for every competition.
- The Member and Past Competitions pages aren't saved in Settings. The plugin finds them by their shortcode, so keep them published.
- New installs start with results **Private**. If members say the results page says "These results aren't public", that's why.
- Only JPEG images are accepted. There's no setting to allow other formats.
- The `[competition_slideshow]` page shows a category's images, without names, to anyone who can open it, so it can show them before voting does. Most clubs use the slideshow on **Voting Controls** instead.
- The plugin looks for shortcode pages among the first 100 pages of the site. If you have more than that, set the page addresses in Settings rather than relying on it finding them.

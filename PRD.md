# LeanPM — Product Requirements (v0.1)

**Owner:** Akshat Srivastava · **Date:** 15 Oct 2026 · **Status:** Draft

## 1. Problem

Design teams track work in ClickUp or Trello, but those tools are heavy, expensive per seat, and keep the data in someone else's system. Akshat wants a small, self-hosted tool for his design team, with only the features they actually use: a board, a list, tasks with owners and deadlines, comments, files, and an easy way to get the data out for reports.

## 2. Goals

1. Run the team's design work from a Kanban board and a list view.
2. Keep every task's history (comments, files, status changes) in one place so it can be picked up again later.
3. Export work to CSV, filtered by team member and date range, for reports such as "what did Ravi ship in the last 3 months?"
4. Support several organizations (e.g. one per client), each with its own data.
5. Run on the existing Hostinger account.

**Non-goals for v1:** Google Sheets sync, time tracking, automations, AI, docs/wiki, chat, mobile apps, integrations, guest/client access, billing.

## 3. Users

- **Owners** (Akshat first, created by the installer): run LeanPM itself from **Manage LeanPM**. They create, rename and delete organizations, add an organization's admin, and add or remove other owners. That is all they can do as owners. Creating an organization does **not** make them a member; to work inside one, they add their own email as a member or admin like anyone else. An owner can't remove themselves, so there is always at least one.
- **Members**: added by an owner (as an organization's admin), or by anyone with the *Manage members* permission. What each member can do is set member by member with checkboxes (see 5.1a).

## 4. Structure

```
Organization (e.g. Acme Studio)
 └── Project (e.g. "Creative & Design Hub")
      └── Task
           ├── Subtasks (tasks with a parent)
           ├── Comments
           ├── Attachments
           └── Activity log
```

- A user can belong to several organizations and switch between them from the top-left switcher.
- Statuses are set **per project**, so different projects can use different workflows.

## 5. Features

### 5.1 Organizations and members
- Create an organization (owners only): name, first project and its template, and optionally who runs it (name + email). That person becomes its admin with every permission and gets an invite email. The owner creating it isn't added unless they enter their own email.
- **Manage LeanPM** (owners): every organization with its admins and size, and **Add admin**, **Rename** and **Delete** for each; plus the list of owners and **Add owner** / **Remove owner**. A new owner gets an email with a set-password link.
- **Your account:** change your name, your sign-in email (asks for your current password) and your password.
- **Add a member:** enter their name and email.
  - They get an **invite email** with a one-time link to set their password, valid for 7 days. Someone who already has an account just gets an "added to <organization>" email.
  - The link is also shown to the admin, in case the email doesn't arrive (or email isn't set up yet). It's never shown for an owner's account or for someone who's also in another organization: those links go by email only, so one org's admin can't take over an account that reaches further.
  - **Resend invite** appears for people who haven't signed in yet.
- **Password resets:**
  - An admin's **Reset password** makes the old password stop working and emails a link to choose a new one, valid for 3 days.
  - **Forgot your password?** on the sign-in page emails a link valid for 1 hour. It's rate-limited, and it gives the same answer whether or not the email has an account.
  - Links work once. Only a hash of each link is stored.
- One person can be a member of several organizations, with different permissions in each.
- Deactivate a member. They can no longer sign in, but their tasks, comments, and history stay and show their name as "(inactive)". Nobody is ever hard-deleted, so reports stay accurate.
- Each organization's data is fully separate.
- **Rename** an organization from Manage LeanPM (owners) or its Settings (members with *Organization settings*).
- **Delete an organization** (owners, from Manage LeanPM): this permanently removes its projects, tasks, comments, files, and memberships. You confirm by typing the organization's name. People's accounts stay, because they may belong to other organizations.

### 5.1b Sign in with Google
- When Google credentials are configured, the sign-in page shows **Sign in with Google**. Email and password still work.
- Google sign-in is **only for people already added as members**. The Google account's verified email must match their LeanPM email, or the Google account they connected under Your account. It never creates accounts.
- The first Google sign-in links that Google account to the user. A member who signs in with Google never has to replace their temporary password.
- Under Your account, a member can connect or disconnect Google. Connecting is how someone whose Google email differs from their LeanPM email can use Google.
- **Optional:** allow only certain email domains (e.g. example.com).
- **Security:** sign-in uses Google's standard OpenID Connect flow and checks that the request started in LeanPM and isn't replayed. It also checks that Google issued the sign-in to LeanPM, hasn't expired, and that the email is verified. Deactivated members can't sign in this way either.

### 5.1a Member permissions
When adding or editing a member, the admin first picks a **starting preset** and can then tick or untick any individual permission. The member's exact checkboxes are what get saved, so every member can be set up differently.

**Project access**
- [ ] All projects (including ones created later), **or** only the projects selected from a list

**Tasks**
| Permission | Notes |
|---|---|
| View tasks | Always on for the projects they can access |
| Create tasks and subtasks | |
| Edit tasks | No / **own tasks** (assigned to or created by them) / **all tasks**. Covers title, description, and subtasks. |
| Change status (move cards) | No / own / all. Can be on even when editing is off. |
| Assign / unassign people | No / own / all |
| Set priority, dates, and custom fields | No / own / all |
| Delete tasks | No / own / all. Moves the task and its subtasks to Trash. The Owner, and anyone allowed to delete all tasks, can restore it. |

**Comments and files**
| Permission | Notes |
|---|---|
| Comment | Members can always edit or delete their own comments |
| Upload files | |
| Delete anyone's comments and files | Moderation |

**Workspace**
| Permission | Notes |
|---|---|
| Create, rename, and archive projects | |
| Configure stages | Add, rename, reorder, and recolor a project's board columns, or switch them to a template. Also manages the project's custom fields. |
| Export CSV reports | Can be limited to **their own tasks only** |
| Manage members | Add or deactivate members and set permissions. A member can never grant permissions they don't have themselves. |
| Use meeting notes | Keep meeting notes docs and see shared ones |
| Organization settings | Name and logo |
| Manage storage | The Storage page: every file, page and site folder with its task; bulk delete old ones; clean up unused files on disk. Admin only by default; existing custom members fall back to their preset. |

**Presets** (they only fill in the checkboxes as a starting point)
| Preset | What it turns on |
|---|---|
| Admin | Everything |
| Lead | Everything except Manage members, Organization settings and Manage storage |
| Designer | Create tasks; edit, move, assign, and set dates on own tasks; comment; upload; export own tasks |
| Viewer | View and comment only |

A permission change takes effect on the member's next page load. The member's profile shows a summary such as "Designer (customized)" when their checkboxes no longer match the preset.

### 5.2 Projects
- Create, rename, and archive projects inside an organization.
- A new project starts from a stage template (5.3), which can then be edited.

### 5.3 Customizable stages (board columns)
- Every project has **its own stages**. Changing one project's stages never affects another project.
- **Editing:** add, rename, recolor, reorder, and delete stages at any time (Project settings, or "Edit stages" on the board).
- **Stage type:** each stage is `Not started`, `In progress`, or `Done`. Moving a task into a "Done" stage sets its `completed_at`, which the reports rely on.
- **Deleting a stage** that still has tasks asks where to move them.
- **Templates:** a new project starts from one of three templates, picked when the project is created:

| Template | Stages | Starting fields (5.6a) |
|---|---|---|
| **Design task** (default) | Requested → In Progress → For Review → Revisions → Approved | Figma file (link) |
| **Project management** | Backlog → To Do → In Progress → Blocked → Done | Doc link (link), Estimate (hours) (number) |
| **Task review** | Submitted → In Review → Changes Requested → Approved / Rejected | Submission link (link), Reviewer (text) |

- **Switching an existing project to a template:** this replaces its stages. Each task moves to the first new stage of the same type (not started, in progress, or done), so tasks keep their progress and completed dates.

### 5.4 Board view (Kanban)
- One column per status, showing a task count.
- Drag cards between columns to change status, and within a column to reorder.
- A card shows the title, assignee avatars, due date (red when overdue), priority flag, and subtask count.
- "+ Add Task" at the bottom of each column for quick creation (title only).
- Toolbar: filter by assignee, priority, and due date; search by title; show/hide closed tasks.

### 5.5 List view
- The same tasks shown as a table, grouped by status (groups can collapse).
- Columns: Title, Assignees, Priority, Start, Due, Created, Status.
- Sort by any column. Uses the same filters as the board.
- Edit fields directly in the row (status, assignee, priority, dates).
- A **Board | List** toggle switches views and remembers the last one used per project.
- **List → Recent updates** (next to *By stage* in list view, or press **U**): tasks ordered by their latest update, newest first, grouped by day (Today, Yesterday, then dates). It answers "what did I work on yesterday?".
  - **By me** (default): only tasks where you commented, added a file or changed something (stage, dates, assignees, description, subtasks…), ordered by *your* latest update. **By anyone**: everyone's latest update.
  - A *Last update* column says who did what and when, e.g. "You commented · 2:39 pm". Subtasks you updated show under their parent's name. The usual filters still apply, and the choice is remembered per project.

### 5.5a Files tab
- A third tab next to **Board | List** shows every file shared in the project, on tasks, subtasks, and comments, newest first.
- Each file shows a preview (images) or a file-type tile, its name, size, date, and who uploaded it, plus the task it belongs to. Clicking the task opens it.
- Filter by type: Images, PDFs, Docs & sheets, Design files (.fig, .psd, .ai, .sketch …), Other. Search by file name or task title.
- Members can delete their own files; members with *Delete anyone's comments and files* can delete any file.
- Files deleted with their task or moved to Trash don't appear.

### 5.5b Sidebar
- The sidebar can collapse into a thin rail showing only icons, using the toggle at the top or the `[` key. Each browser remembers the choice.
- In the rail, projects show as colored letter tiles. Hovering over or tabbing to any icon shows its name in a tooltip.

### 5.6 Task
| Field | Notes |
|---|---|
| Title | Required |
| Description | Rich text: bold, lists, links, headings |
| Status | From the project's statuses |
| Assignees | Several allowed. A new task is assigned to the person who creates it; change it from there. CSV imports use the file's assignees. |
| Priority | Urgent / High / Normal / Low / None |
| Start date | Optional |
| Due date | Optional; overdue is highlighted |
| Created at / Created by | Set automatically, read-only |
| Completed at | Set automatically when the task moves to a Done status; cleared if it moves back |

- Clicking a task opens a detail panel, as in the ClickUp screenshot: fields on the left, Activity and comments on the right.

### 5.6a Custom fields per project
- Each project has its own **fields**, e.g. **Figma file** on design projects. You add, rename, reorder, and delete them in Project settings → Fields. A project template adds a starting set, and "Add a template's fields" adds any of a template's fields the project is missing.
- **Types:** Link, Text, Number, Date, Dropdown (options you define), and Checkbox. An existing field keeps its type. To change it, delete the field and add it again.
- **Where they show:**
  - Task panel: an editable row under Priority. Links get an "Open Figma" (or "Open docs.google.com"…) button.
  - Board cards: link fields appear as chips that open the link.
  - List view: one sortable column per field.
  - Tasks CSV: one column per field name.
- Editing a field's value uses the *Set priority, dates and custom fields* permission. Values are validated: a real link, a number, a valid date, or one of the dropdown options.
- Changing a value is recorded in the task's history ("set Figma file to …"). Deleting a field removes its values.

### 5.7 Subtasks
- Add a new subtask from inside a task.
- **Link an existing task as a subtask** by searching tasks in the same project and picking one.
- Detach a subtask, which turns it back into a normal task.
- Subtasks have the full set of task fields.
- Only one level of nesting: a subtask can't have its own subtasks. This keeps the board and reports simple.
- The parent task shows its subtasks' progress ("2 of 3 done").
- The board shows parent tasks only, with a subtask count. A toggle shows subtasks as separate cards.
- **On the board, by dragging:**
  - Click a card's subtask count (or press S on it) to open its subtasks inside the card. Each one can be ticked done, opened, or dragged.
  - Hold a card over the middle of another card and it shows "Make it a subtask". Drop it there and it becomes that card's subtask. Only main tasks without subtasks of their own can go under another main task, and you need edit rights on both.
  - Drag a subtask out of its card into a column and it becomes a main task in that stage and place. Drop it on another card to move it under that one instead. Drop it back on its own card to cancel.

### 5.8 Comments
- Post comments on a task as plain text with links. @mentions can come later.
- Edit or delete your own comments; edits are marked "edited".
- Comments show in the Activity panel in time order, alongside system events.

### 5.8a @mentions
- Type `@` in a comment or in a task description to open a list of the people who can open that project. Arrow keys plus Enter (or a click) inserts the person.
- Mentions are highlighted in comments and appear as chips in descriptions. The task's history records "mentioned Ravi Dutta".
- Each mentioned person gets one email: who mentioned them, the task, the text, and a button that opens the task. Editing a comment or description only emails people who weren't already mentioned in it. Nobody gets an email for mentioning themselves.
- Emails are queued and sent right after the save, with a cron job retrying any that failed. They go out from a Hostinger mailbox over SMTP.
- Each person can turn mention emails off under Your account.

### 5.8b Notifications
- **Sidebar → Notifications** (G I), with an unread count that refreshes every minute.
- You're notified when someone else (never for your own actions, and only about tasks you can open):
  - **@mentions** you in a comment or a task description. The email for mentions still goes out as before.
  - **Comments** on a task you're assigned to or created. If the comment also mentions you, you get just the mention.
  - **Assigns** you to a task.
  - **Completes** (moves to a Done stage) a task you're assigned to or created.
- The page: tabs **All · Unread · Mentions · Assigned to me** (keys 1–4), grouped Today / Yesterday / Earlier this week / Older. Each row shows who, what, the task (with its parent for a subtask), the comment quoted, the task's current stage, project, and time.
- **Reply / Open task** (or click the row, or Enter) opens the task in the quick view on the same page, with that comment highlighted and the cursor in the update box.
- Read state: opening a task anywhere marks its notifications read. U toggles read/unread on a row; **Mark all as read** (Shift+R).

### 5.9 Attachments
- **AI / Claude prototypes** have their own section on a task (between Docs and Files, in the task panel and the quick view): HTML pages and site folders show there as cards (name, Site folder / HTML page, size, *Shared*) that open the viewer, with **Upload folder** and **Upload zip or HTML** (zips uploaded there are always unpacked). Files lists everything else.
- **HTML pages and site folders.** Attach a single page (.html, .htm), or a whole site: a page plus its pictures, videos, CSS and scripts (a Claude artifact, an exported prototype…).
  - **Uploading a .zip asks** "Website / Claude artifact" (unpack it into a site folder and open its page) or "Just a zip file" (kept as one file, e.g. a batch of photos). Only the first is unpacked; the zip itself is then dropped so nothing is stored twice. A zip of a single folder opens that folder.
  - **Upload folder** (task panel, quick view): pick or drop a folder from the computer; it becomes a site folder on the task, no zip needed.
  - **Which page opens:** `index.html`, else the shallowest page. With several pages the viewer has a *Start page* picker; people who can change the site save it for everyone, others just browse.
  - **Sync folder** (viewer bar), like an FTP client: pick or drop the folder again. The browser fingerprints each file (SHA-256) and compares with the server: *new*, *changed*, *unchanged (skipped)*, *only on the server*. Choose **Only new and changed files** (default) or **Upload all files again**, and optionally **delete files on the server that aren't in this folder**. Everything goes into the same site folder (never a new one), in batches with a progress bar. Dotfiles, `__MACOSX` and `node_modules` are skipped. Each sync is recorded on the task ("synced the folder X: 2 new, 1 changed").
  - Who can sync or set the start page: whoever added the site, or anyone who can edit the task (with *Upload files*). Download gives a zip of the site's current files.
  - The viewer: a LeanPM bar (name, task, who added it, Start page, Sync folder, Reload, **Full page ↗**, **Share link**, Download) above the page in a sandboxed frame. Videos stream with seeking (byte ranges); every file is revalidated, so a sync shows at once.
  - A single .html can also load pictures or videos uploaded to the same task, if the page names them.
  - **Share link:** *Create link and copy* makes a public link (`/h/{random key}/`) that anyone can open without signing in. It shows the page alone, no LeanPM bar, with its pictures and videos. *Turn off link* stops it at once; sharing again makes a new link. Who can share: whoever added the file, or anyone who can edit the task. Recorded in the task's history.
  - Security: pages and their files are served with a CSP sandbox and no allow-same-origin, in the viewer and on share links, so a page's scripts run with an origin of its own: they can't read LeanPM's cookies, storage or pages, or call the API as the user. Every path is checked (nothing outside the site folder; at most 2,000 files and 500 MB per site, each file up to the upload limit), and nothing is ever run on the server (a .php in a site downloads as a file). Share links send no referrer and aren't indexed.
- Upload files to a task or to a comment by drag-and-drop or the file picker. Drop files anywhere on the left of a task to add them to its Files; drop them on the activity side to post them as a comment straight away (with anything already typed). The area lights up and says what will happen. The quick view works the same way, and a file dropped anywhere else never makes the browser leave the page.
- Files are stored on the Hostinger server, not a third-party service.
- Image previews; other files show as a download link.
- Size limit per file can be configured (default 25 MB).
- Files can only be downloaded by members of that organization.
- Files that could run on the server (.php, .js, .exe, and similar) are refused as single files. Zip them first (inside a zipped site they are only ever served as files, never run).

### 5.9a Storage
- **Workspace → Storage** (permission *Manage storage*; Admin by default) lists every file, HTML page and site folder in the organization: type, name (opens it), **task and project** (links to the task; "In Trash" if the task is trashed), who added it, **uploaded** date and time, **last changed** (a site's last sync), size, and whether it has a public link.
- Totals at the top: space used by task files (and which types take the most), what hasn't changed in 90+ days (with *Show them*), meeting-notes images, and **leftovers on disk**: files no task uses any more (e.g. from tasks deleted for good), with **Clean up**.
- Filter by search (file or task), type (site folders, HTML pages, images, videos, zips, docs, design files), project, who added it, and age (older than 30 / 90 / 180 / 365 days, or added in the last 7). Sort by name, task, uploaded, last changed or size. Filters are remembered.
- Tick rows (or all shown) and **Delete for good**: the files and site folders are removed from the server (share links stop working), the tasks stay, and each task's history says the file was removed. The confirmation says how much space it frees.

### 5.10 Activity log
- Records task creation, status changes, assignee changes, date changes, priority changes, subtasks added or removed, and files added.
- Each entry has who did it and when ("You changed status: In Progress → For Review · Oct 13, 3:49 pm").

### 5.11 CSV export (reports)
- An **Export** button at the organization or project level.
- Filters:
  - **Team member** (one, several, or all)
  - **Date range**, with presets (last 30 / 60 / 90 days, this quarter) or a custom range
  - **Date basis**: which date the range applies to (created, completed, or due)
  - Project(s), status(es)
  - Whether to include subtasks
- One row per task, with these columns:
  `Task ID, Title, Project, Parent Task, Status, Priority, Assignees, Created By, Created At, Start Date, Due Date, Completed At, Days to Complete, Overdue (Y/N), Comment Count, Attachment URLs, Task URL`
- Optional second file: **comments export** (`Task ID, Task Title, Author, Comment, Posted At`).
- UTF-8 with BOM so Excel and Google Sheets open it cleanly.

### 5.11a CSV import
- An **Import** button on each project (for anyone who can create tasks) opens a three-step flow:
  1. Upload a CSV.
  2. Check how the columns match LeanPM's fields.
  3. Preview the first rows, then import.
- **Column matching:** columns are matched automatically by name. This covers LeanPM's own export, ClickUp ("Task Name", "Date Closed" …), Trello, and hand-made sheets. Any column can be changed or skipped, including mapping to the project's custom fields or "Add as a comment".
- **What gets read:**
  - Stages are matched by name. Unknown stages go to a stage you choose.
  - Priority accepts Urgent/High/Normal/Low, 1–4, or P1–P4.
  - Assignees are matched by name, email, or a unique first name.
  - Dates can be 2026-10-15, 15/10/2026 (or US month-first), "15 Oct 2026", or ClickUp's long dates.
  - A "Parent task" title makes the row a subtask.
  - Done-stage tasks get their completed date from the file, or today.
- **Afterwards:** a report lists anything that couldn't be matched (stages, people, dates, field values, rows with no title). The imported tasks themselves are kept.
- **Limits and permissions:** up to 2,000 rows or 5 MB per file. Columns the person isn't allowed to set (assignees, priority/dates/fields) are skipped and reported. The import page offers a sample CSV with the project's stages and fields.

### 5.12 Meeting notes
- The Meeting notes page has tabs at the top: **All**, **Only me** (private docs) and **Shared** (shared with the organization), each with a count; the doc cards below follow the tab.
- **Docs:** one running doc per meeting series, e.g. "Internal stand-up", "Weekly client call", or "Sales team sync". Listed under **Meeting notes** in the sidebar.
  - A doc is private to the person who created it unless shared with the organization.
  - Members can read a shared doc and add their own entries. Only the creator can edit others' entries, change the doc's settings, or delete it.
- **Entries:** a doc is a stream of dated entries, newest first, each headed like "Today · Tuesday, 10 November 2026 · 3:23 pm" with an optional title.
  - Opening a doc puts a fresh entry for *now* at the top with the cursor in it. It's only saved once something is written, so viewing a doc never leaves empty entries.
  - **+ New entry** starts another, e.g. a second meeting the same day.
  - Older entries stay editable and save automatically.
- **Writing:** bold, italic, headings, lists, and links. Pasting a URL makes it a link, and Cmd/Ctrl+click opens a link.
- **Images between the text:** add PNG, JPEG, GIF or WebP images (up to the upload limit) with the toolbar's **Image** button, by pasting a screenshot, or by dragging files in.
  - They go exactly where the cursor is. Mid-line, the line splits around the image. While dragging, a lime caret shows where the image will land.
  - Drag an image that's already in the notes to move it, even into another entry you can edit.
  - Click an image for **S / M / Full** size, **Open** (full size in a new tab), or **Remove** (Delete key). Images under 480 px wide start at a smaller size. Read-only entries open an image when you click it.
  - Images are stored outside the web root (`storage/uploads/{org}/notes/{doc}/`) and served only to people who can open the doc. Saved text keeps an image only if it was uploaded to that doc. Deleting the doc deletes its images.
  - Exports: the PDF view shows the images, Word embeds them, and Markdown and text show “[Image: name]”.
- **Create a task from a line:** type `/` (or `\`) at the end of a line and choose **Task** (or click **Task** in the toolbar).
  - The line becomes an inline form: a TASK tag, the name prefilled from the line, a project picker, and ✓ / ✕. Enter creates the task and the cursor moves to a new line.
  - The line then shows a **live task chip** with a checkbox (ticked when done), title, current stage, project, people, and due date.
  - The task's history records which meeting doc it came from.
- **Default project:** each doc has a "New tasks go to" project, or the **Inbox** if none is set. It can be overridden on each task.
- **Task quick view:** clicking a task chip opens a full task editor in a side panel, without leaving the notes. "Open task" opens the task on its board.
  - **Details:** stage, assignees, start and due dates, priority, project, the project's custom fields (e.g. Figma file), and created/completed.
  - **Description:** rich text that saves automatically.
  - **Subtasks:** add, open, and detach.
  - **Files:** drop in or upload, with image previews.
  - **Updates:** comments, with attachments.
  - **Doc Settings → "Task quick view shows":** choose which sections appear (Assignees, Dates, Priority, Custom fields, Description, Subtasks, Files, Updates). All are on by default; Stage and Project always show.
- **Side panel:** lists *Tasks from this doc* (open first, done collapsed) with live stages, and *Meetings*, a list of earlier entries to jump to.
- **Permission:** *Use meeting notes* is on for Admin, Lead, and Designer, and off for Viewer. Creating tasks still needs *Create tasks*.

### 5.12a Meeting notes and tasks; export
- **Main task from the doc itself** (optional). The **New doc** dialog and **Doc settings** have a *Main task* choice: none, **pick an existing task** (search; main tasks only), or **create a new main task** (named in the dialog, or after the doc; created in the doc's project and assigned to you). Every task added in the doc then becomes its subtask. Settings can also keep, change, or disconnect it.
- **Connect a doc to a task** (optional). In a task's **Docs** section: **+ New doc** starts a doc named after the task (shared with the organization) and opens it; **Connect a doc** picks one of your own docs. A doc is connected to one task at a time, and only to a main task (not a subtask).
- **While a doc is connected, tasks you create in it become subtasks of that task**, in its project. The doc shows a banner with a link to the task, and the task draft says “Subtask · ↳ task name”. Disconnect from the doc's Settings or with × in the task's Docs list (only the doc's creator can connect or disconnect it).
- The task's history records connecting and disconnecting. The quick view lists connected docs, and the Meeting notes list shows each doc's task.
- **Export** a whole doc from its Export menu: **PDF** (a clean print view: choose “Save as PDF”), **Word (.doc)**, **Markdown (.md)** or **plain text (.txt)**. Entries keep their headings, lists, links and images; task chips become checkboxes with each task's current stage and project.

### 5.13 All tasks and the Inbox
- **All tasks** (sidebar) lists every task the member can see, grouped by project, with search, *Assigned to me*, *Hide done*, and *Show subtasks*.
  - The sidebar shows how many open tasks are waiting in the Inbox.
- **Inbox:** every organization has one, for tasks that aren't in a project yet, such as ones from meeting notes. It's shown first and highlighted, with a **Move to project…** picker on each task. All members can see it.
- **Moving a task to another project** (from All tasks, or the quick view's Project field):
  - Its subtasks move with it.
  - Its stage is matched by name, otherwise by kind (not started / in progress / done), keeping its completed date.
  - Custom field values carry over to fields with the same name and type.
  - It's recorded in the task's history. A subtask moved on its own becomes a normal task.
- **Bulk actions (list):** tick tasks (Shift+click ticks a range; X ticks the focused task; a group's header box ticks the whole group). A bar appears above the list with **Move to project…**, **Move to Trash**, and **Clear** (Esc).
  - Each task is checked on the server on its own. Tasks you can't change are skipped, and the message says how many.
  - Subtasks travel with their parent and aren't moved on their own.

### 5.14 Keyboard
Everything can be done from the keyboard, and the app shows which keys work as you go.
- **⌘K / Ctrl+K** (or `/`) opens a palette from any page: search tasks across every project you can open (recent ones show before you type), jump to any page or project, or run an action. ↑↓ to move, Enter to open. A task opens in place on its board or in the quick view, otherwise on its board.
- **When a task opens, the cursor is in the comment box.** ⌘/Ctrl+Enter sends. Esc leaves the box; with nothing typed it closes the task and focus returns to its card.
- **Board:** arrows move between cards, Enter opens, Shift+←/→ moves the card to the previous/next stage, S shows or hides the card's subtasks, N adds a task, B / L / F switch views. A hint pill at the bottom shows these while a card has focus.
- **Anywhere:** G then A / N / M goes to All tasks / Meeting notes / Members; `[` collapses the sidebar; `?` shows every shortcut.
- **All tasks** has a List and a Board view (B / L). On the board each project is a column, Inbox first; dragging a card (or Shift+←/→) moves the task to that project.

## 6. Data model (draft)

```
users            id, name, email, password_hash, avatar_url, is_owner, must_change_password,
                 created_at, last_login_at
organizations    id, name, slug, logo_url, created_at
memberships      id, user_id, org_id, preset, permissions (JSON of ticked boxes),
                 all_projects (bool), active (bool), joined_at
membership_projects  membership_id, project_id     -- used when all_projects = false
projects         id, org_id, name, archived, created_at
statuses         id, project_id, name, color, type(open|active|done), position
tasks            id, project_id, parent_id NULL, status_id, title, description,
                 priority, start_date, due_date, position,
                 created_by, created_at, updated_at, completed_at, deleted_at
task_assignees   task_id, user_id
comments         id, task_id, user_id, body, created_at, edited_at
attachments      id, task_id, comment_id NULL, user_id, file_name, path, size, mime, created_at
activity         id, task_id, user_id, action, from_value, to_value, created_at
login_attempts   email, ip_hash, attempted_at            -- rate limiting
```

## 7. Technical approach

This follows the same setup as Rare Flavours and Wear Human.

- **URL:** `https://leanpm.houseofjugaad.in`. It's a subdomain on the existing Hostinger **Business** shared plan, deployed into that subdomain's folder.
- **Stack:** plain **PHP 8.3** and **MariaDB**, server-rendered, with vanilla JS. There's no Composer and no build step. Locally it runs on SQLite with `php -S`.
- **Code layout:** the same as Rare Flavours:
  - `app/Core` holds Router, Database (PDO with prepared statements), Auth, Csrf, Session, Validator, and View.
  - `app/Controllers`, `app/Models`, `app/Services`, and `app/Views` hold the app itself.
  - `public/` is the front controller.
  - `database/schema.sql` and `database/migrations` hold the schema.
  - `bin/install.php` and `bin/migrate.php` set up and upgrade the database.
- **Source control:** a private GitHub repo, `srivastavaakshat/LeanPM`, managed with GitHub Desktop.
  - Hostinger pulls it through hPanel → Git using a read-only deploy key.
  - A push webhook deploys automatically.
  - A root `.htaccess` sends every request into `/public` and blocks `app/`, `config/`, `storage/`, and `bin/`.
- **Secrets:** `config/local.php` exists only on the server and is git-ignored. Deploys never touch the database, the config file, or the uploaded files.
- **Board interactions:** native drag-and-drop, or a small vendored library (SortableJS) committed to the repo. There is no CDN dependency.
- **Files:** stored in `storage/uploads/{org}/{task}/`, outside the web root. They are served through `/files/{id}`, which checks that the viewer belongs to the organization.
  - On shared hosting, this needs `upload_max_filesize` set to 25M or more in hPanel's PHP options.
- **Security:**
  - Authentication: bcrypt passwords, session cookies, CSRF tokens on every form and AJAX call, and sign-in rate limiting.
  - Authorization: every query is scoped to the organization and checked against the member's permissions on the server. Hidden buttons are never the only protection.
- **Backups:** Hostinger's daily backups on the Business plan, plus a full JSON/CSV export in Settings.
- **Docs in the repo:** `README.md` (running it locally), `DEPLOY.md` (step-by-step hPanel setup, in the same style as the other projects), and `CLAUDE.md` (working notes).

## 8. Success criteria

- The design team moves off ClickUp for day-to-day work within 2 weeks of launch.
- Exporting a "member × last 3 months" report takes under 30 seconds.
- Board loads in under 1 second with 500 tasks.

## 9. Later (not v1)

email when you're assigned a task · project-level files and links (not attached to a task) · tags · Google Sheets sync · recurring tasks · time tracking · calendar view · dashboards and charts inside the app · client guest access · dark mode

## 10. Decisions log

- **15 Oct 2026:** No online/presence indicators.
- **15 Oct 2026:** Email notifications (assignment and @mentions) ship together in a later version. They need a Hostinger mailbox and a cron job.
- **15 Oct 2026:** @mentions with email moved into v1 (comments and descriptions). Assignment emails stay in a later version.
- **10 Nov 2026:** Owners are LeanPM-wide admins, not org members. Creating an organization no longer adds the owner; they can name its admin instead. More owners can be added. New tasks are assigned to their creator by default.
- **10 Nov 2026:** A public landing page at `/` for visitors (why it exists, the main features, a link to build your own from GitHub). Signed-in people still go straight to their workspace. Logo and icon from Akshat's brand files (navy #14213D, lime #B7F34A).
- **10 Nov 2026:** Keyboard-first: ⌘K palette with task search, the comment box focused when a task opens, arrow and Shift+arrow control on boards, a `?` shortcuts sheet and on-screen key hints. All tasks gets a Board view (columns are projects). Board columns look recessed so cards stand out.
- **11 Nov 2026:** Meeting-notes docs can be connected to a task; tasks made in a connected doc become its subtasks. Docs export to PDF (print view), Word, Markdown and text.

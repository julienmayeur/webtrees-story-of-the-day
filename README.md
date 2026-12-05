# Story of the Day for webtrees

Feature a different person each day on the tree homepage or personal page. The block shows a short excerpt from an existing Story, or a visible individual note of at least 25 words. A portrait and a relationship link appear when available.

Click the featured person’s name to open their individual record. Use **Read more** to go directly to the excerpt’s source.

## Installation

Tested on webtrees 2.2.6. Extract the module into `modules_v4/story-of-the-day/` so that this folder contains `module.php`. Enable the module in the control panel, then add Story of the Day to your page layout.

### Moving an existing installation to the English folder

If your module already lives in `modules_v4/story-of-the-day/`, update it in place. If you installed v1.2.1 or earlier in `modules_v4/histoire-du-jour/`, webtrees treats the new folder as a different module. For a one-time switch:

1. Note the block positions and access settings, then remove the old block from each affected tree or personal page you manage.
2. Move the old module folder outside `modules_v4/` as a backup. Install Story of the Day from Custom Module Manager once it offers v1.2.2 or later, or extract the v1.2.2 release ZIP into `modules_v4/`.
3. Enable the new block, restore its access settings, and add it back to the same positions. Users who customized their own personal page may need to add it again.

Your Stories and notes are stored by webtrees and need no migration.

## How it works

People rotate daily at midnight UTC. Each eligible person gets one turn per cycle, regardless of how much they have written. On that person’s next turns, their Stories and eligible notes take turns in a single list, with Stories listed first. A new visible note can enter the list even if its author already has a Story. Visibility and story language restrictions affect the selection for each visitor. The module reads native records and creates no additional tables.

Interface languages include English, French, German, Spanish, Italian and Dutch. Story text stays in its original language.

For Stories with HTML section headings (H1–H6), successive appearances rotate through the introduction and the first paragraph under each authored heading. Untitled paragraphs do not become separate highlights. Unstructured Stories keep their opening excerpt. Read more targets the selected passage.

**Discover another** is a small link beside Read more. It reloads the current page at the same card and advances one eligible person. The link disappears after the last person, or when only one is visible. The selection belongs to that block and URL and resets the next UTC day.

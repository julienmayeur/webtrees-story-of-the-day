# Story of the Day for webtrees

Feature a different person each day on the tree homepage or personal page. The block shows a short excerpt from an existing Story, or a visible individual note of at least 25 words. A portrait and a relationship link appear when available.

Click the featured person’s name to open their individual record. Use **Read more** to go directly to the excerpt’s source.

## Installation

Tested on webtrees 2.2.6. Extract the module into `modules_v4/histoire-du-jour/` so that this folder contains `module.php`. Enable the module in the control panel, then add Story of the Day to your page layout.

## How it works

People rotate daily at midnight UTC. Each eligible person gets one turn per cycle, regardless of how much they have written. On that person’s next turns, their Stories and eligible notes take turns in a single list, with Stories listed first. A new visible note can enter the list even if its author already has a Story. Visibility and story language restrictions affect the selection for each visitor. The module reads native records and creates no additional tables.

Interface languages include English, French, German, Spanish, Italian and Dutch. Story text stays in its original language.

For Stories with HTML section headings (H1–H6), successive appearances rotate through the introduction and the first paragraph under each authored heading. Untitled paragraphs do not become separate highlights. Unstructured Stories keep their opening excerpt. Read more targets the selected passage.

**Discover another** is a small link beside Read more. It reloads the current page at the same card and advances one eligible person. The link disappears after the last person, or when only one is visible. The selection belongs to that block and URL and resets the next UTC day.

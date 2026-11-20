---
name: Nexo
description: A team work desk and client support desk in one app, in the Jira and ClickUp canon with one brand blue for action.
colors:
  primary: "#2385c2"
  primary-hover: "#1c72a8"
  primary-foreground: "#ffffff"
  primary-dark: "#5aaee0"
  primary-hover-dark: "#7cc0e8"
  primary-foreground-dark: "oklch(0.2 0.02 260)"
  ink: "oklch(0.29 0.055 262)"
  ink-secondary: "oklch(0.52 0.03 258)"
  canvas: "oklch(1 0 0)"
  shell: "oklch(0.982 0.003 258)"
  muted: "oklch(0.968 0.004 258)"
  accent: "oklch(0.95 0.006 258)"
  border: "oklch(0.905 0.008 258)"
  input-border: "oklch(0.86 0.012 258)"
  ink-dark: "oklch(0.86 0.015 255)"
  ink-secondary-dark: "oklch(0.7 0.02 255)"
  canvas-dark: "oklch(0.22 0.008 255)"
  card-dark: "oklch(0.245 0.009 255)"
  shell-dark: "oklch(0.2 0.008 255)"
  muted-dark: "oklch(0.27 0.009 255)"
  accent-dark: "oklch(0.3 0.011 255)"
  border-dark: "oklch(0.32 0.01 255)"
  input-border-dark: "oklch(0.38 0.012 255)"
  success: "oklch(0.52 0.13 155)"
  warning: "oklch(0.78 0.15 75)"
  warning-ink: "oklch(0.5 0.12 60)"
  danger: "oklch(0.55 0.2 27)"
  info: "oklch(0.55 0.17 255)"
  note: "oklch(0.968 0.004 258)"
  note-border: "oklch(0.7 0.15 70)"
  note-foreground: "oklch(0.42 0.08 70)"
  lozenge-open: "#44546f"
  lozenge-progress: "#0c66e4"
  lozenge-review: "#6e5dc6"
  lozenge-resolved: "#1f845a"
  contrast-ink: "#172b4d"
typography:
  headline:
    fontFamily: "Google Sans, Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.25rem"
    fontWeight: 600
    letterSpacing: "-0.025em"
  title:
    fontFamily: "Google Sans, Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 600
    lineHeight: 1
  panel-title:
    fontFamily: "Google Sans, Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "13px"
    fontWeight: 600
  body:
    fontFamily: "Google Sans, Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
  label:
    fontFamily: "Google Sans, Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "11px"
    fontWeight: 600
    letterSpacing: "0.025em"
  lozenge:
    fontFamily: "Google Sans, Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "11px"
    fontWeight: 700
    lineHeight: 1
    letterSpacing: "0.025em"
  stat:
    fontFamily: "Google Sans, Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 600
    letterSpacing: "-0.025em"
    fontFeature: "tnum"
  numeric:
    fontFamily: "Google Sans, Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 600
    fontFeature: "tnum"
rounded:
  sm: "2px"
  lozenge: "3px"
  md: "4px"
  lg: "6px"
  xl: "8px"
  2xl: "10px"
  pill: "9999px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "12px"
  lg: "16px"
  xl: "20px"
  2xl: "24px"
components:
  button-primary:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.primary-foreground}"
    rounded: "{rounded.md}"
    padding: "0 12px"
    height: "32px"
  button-primary-hover:
    backgroundColor: "{colors.primary-hover}"
  button-disabled:
    backgroundColor: "{colors.muted}"
    textColor: "{colors.ink-secondary}"
  button-outline:
    backgroundColor: "{colors.canvas}"
    textColor: "{colors.ink}"
    rounded: "{rounded.md}"
    height: "32px"
  button-outline-hover:
    backgroundColor: "{colors.accent}"
  button-sm:
    rounded: "{rounded.md}"
    padding: "0 10px"
    height: "28px"
  input:
    backgroundColor: "{colors.canvas}"
    textColor: "{colors.ink}"
    rounded: "{rounded.md}"
    padding: "4px 10px"
    height: "32px"
  search-field:
    backgroundColor: "{colors.muted}"
    textColor: "{colors.ink-secondary}"
    rounded: "{rounded.md}"
    padding: "0 12px"
    height: "32px"
  nav-item-active:
    backgroundColor: "{colors.accent}"
    textColor: "{colors.primary}"
    rounded: "{rounded.md}"
    height: "32px"
  quick-view-selected:
    backgroundColor: "{colors.accent}"
    textColor: "{colors.ink}"
    rounded: "{rounded.md}"
    height: "32px"
  table-header:
    backgroundColor: "{colors.muted}"
    textColor: "{colors.ink-secondary}"
    typography: "{typography.label}"
    height: "36px"
  status-lozenge:
    typography: "{typography.lozenge}"
    rounded: "{rounded.lozenge}"
    padding: "0 6px"
    height: "20px"
  status-button:
    typography: "{typography.lozenge}"
    rounded: "{rounded.md}"
    padding: "0 12px"
    height: "32px"
  tag:
    rounded: "{rounded.lozenge}"
    padding: "0 6px"
    height: "20px"
  panel:
    backgroundColor: "{colors.canvas}"
    rounded: "{rounded.lg}"
    padding: "16px"
  stat-cell:
    backgroundColor: "{colors.canvas}"
    padding: "12px 16px"
  board-card:
    backgroundColor: "{colors.canvas}"
    rounded: "{rounded.md}"
    padding: "12px"
  internal-note:
    backgroundColor: "{colors.note}"
    textColor: "{colors.ink}"
    rounded: "{rounded.md}"
    padding: "10px 12px"
  dialog:
    backgroundColor: "{colors.canvas}"
    rounded: "{rounded.lg}"
    padding: "20px"
---

# Design System: Nexo

## Overview

**Creative North Star: "The Blue Key on the Work Desk"**

Nexo is a work desk in the canon of Jira and ClickUp. It follows the grammar of its sibling product Ticketera. The primary is the Nexo brand blue from the logo. In the light theme, a white work area sits on a cool gray rail. In the dark theme, a graphite work area sits on a deeper rail. Navy ink (light) and pale slate ink (dark) carry the text. One brand blue carries action and selection, and nothing else.

The density is high and aligned. Controls are 32 px tall, table rows are compact, and side panels use a label column and a value column. The system is flat: hairline borders and solid tonal fills separate the surfaces. Shadows are only for floating layers and draggable board cards. Issue state shows as solid uppercase lozenges.

The system refuses the soft rounded-card admin template: big radii, floating shadowed cards, translucent chips and a second display face. Light and dark are equal themes. Each token has a value in both.

**Key Characteristics:**
- One blue for primary buttons, focus rings, links, the active tab line and the selected nav item.
- Solid uppercase lozenges for issue status, with a text label so color is never alone.
- Hairline-bordered flat panels on Canvas, and a Muted header band on every table.
- Solid fills only. The modal scrim is the only translucent layer.
- One family, Google Sans, for the full interface.
- Light and dark used equally. Every token maps in both themes.

## Colors

The palette is a cool navy-and-white neutral base (graphite in dark), one saturated brand blue, two brand accents (purple and green) for charts and the sign-in panel, solid state colors and four fixed status lozenge colors. Every value lives in `resources/css/app.css`.

### Secondary (state colors)
- **Done Green** (success): success ink.
- **Amber** (warning) and **Amber Ink** (warning-ink): warning fill and the readable amber text on light surfaces.
- **Breach Red** (danger): the destructive button fill and error ink.
- **Link Blue** (info): links inside rich content.
- **Banners and alerts:** a Canvas fill with a 1 px border and ink in the state color (success, warning, danger). No tinted fill.
- **Internal Note** (note, note-border, note-foreground): a Muted-gray fill with a saturated amber border and amber ink, for the internal-note surface in the issue timeline and the composer.

### Status lozenges
Four fixed solid colors carry white ink in both themes: **Open Slate** (lozenge-open), **Progress Blue** (lozenge-progress), **Review Violet** (lozenge-review) and **Resolved Green** (lozenge-resolved). A closed issue uses the Muted surface with Slate ink and a 1 px inset Hairline ring.

### Neutral
- **Navy Ink** (ink, ink-dark): body text and headings.
- **Slate** (ink-secondary, ink-secondary-dark): secondary text, labels, timestamps, table headers and disabled button ink.
- **Canvas** (canvas, canvas-dark): the work area, panels, inputs and dialogs. In dark, cards sit one step lighter (card-dark).
- **Cool Rail** (shell, shell-dark): the left rail.
- **Muted** (muted, muted-dark): table header bands, the search field at rest, row hover, skeletons and disabled button fill.
- **Hover Gray** (accent, accent-dark): the hover fill of outline and ghost buttons, issue rows, stat cells and board cards, and the selected quick view.
- **Hairline** (border) and **Field Edge** (input-border): dividers, panel edges and input strokes.
- **Contrast Ink** (contrast-ink): the dark ink that `readableInk()` picks for user-chosen tag colors.

### Named Rules
**The One Blue Rule.** The primary blue means action or selection. Do not use the primary blue for decoration, state or priority.

**The Solid Fill Rule.** Every background and border is a solid token. Do not use an alpha fill or alpha border (`bg-x/20`, rgba, hex-alpha) on a card, badge, chip, button, row or banner. The modal scrim (`bg-black/50`) is the only translucent layer.

**The No Pastel Rule.** Do not use a pale tinted fill (a `-soft` token, `bg-x-50`, `bg-x-100`) for a chip, badge, banner, row, nav item or icon box. Use a neutral token (Canvas, Muted, Hover Gray) with ink or a 1 px border in the color, or a saturated fill with white ink.

**The Readable Ink Rule.** A user-chosen color (tag, project) is a solid fill. Its text color comes from `readableInk()`, which picks white or Contrast Ink by contrast.

**The Equal Themes Rule.** A new token gets a light value and a dark value in the same change. Neither theme is the fallback.

## Typography

**Body Font:** Google Sans (with Instrument Sans, ui-sans-serif, system-ui)
**Display Font:** Google Sans (the `font-title` token resolves to the same family)

**Character:** One humanist sans at a 14 px base. Weight and size make the hierarchy, not a second family.

### Hierarchy
- **Headline** (600, 20 px, tight tracking): the page title in `Heading` and the settings title.
- **Title** (600, 16 px): card titles and section titles.
- **Panel Title** (600, 13 px): the 40 px header of side panels, and the label column beside detail values.
- **Body** (400, 14 px): the default text, table cells, buttons and inputs.
- **Label** (600, 11 px, 0.025em tracking, uppercase): table column headers and stat cell labels.
- **Lozenge** (700, 11 px, 0.025em tracking, uppercase): status lozenges, the status button and the internal-note tag.
- **Stat** (600, 24 px, tight tracking, tabular figures): the value in a stat cell.
- **Numeric** (600, 12 px, tabular figures): issue keys, counts and dates.

### Named Rules
**The One Family Rule.** Google Sans is the only family. Do not add a display face or a serif.

**The Tabular Key Rule.** Issue keys, counts, times and dates use tabular figures, so columns of numbers align.

**The Uppercase Is Structure Rule.** Uppercase 11 px text is only for a column header, a stat label or a state lozenge. Do not put an uppercase label above a page title.

## Layout

The shell has a left rail, a 56 px top bar on Canvas with a bottom hairline, and a content column. The rail header is 56 px tall with a bottom hairline, in line with the top bar. Below it, the rail holds three groups: the cross-project links (dashboard, issues, documents, calendar), the tools (timesheet, invoicing, prompts, vault), and the project list. A project row shows its 12 px color square and links to the first project section the viewer may open. The top bar holds the rail trigger, the breadcrumb, a centered search field (max 448 px, Ctrl+K), and the to-do, notification, theme and user controls.

Spacing follows a 4 px base: 4, 8, 12, 16, 20 and 24 px. Controls are 32 px tall, small controls 28 px, table header bands 36 px, issue rows 44 px, panel headers 40 px. Panel bodies use 16 px padding and 12 px gaps. Detail rows use a 104 px label column.

Below 768 px, the issue list shows a bordered list of cards instead of the table, and the rail becomes a sheet.

## Elevation & Depth

The system is flat at rest. Hairline borders and tonal fills (Canvas on Cool Rail, the Muted header band) make the depth.

### Shadow Vocabulary
- **Card Lift** (`box-shadow: 0 1px 1px rgba(9,30,66,0.25)`): board cards only, so a card reads as a thing to drag.
- **Popover** (`shadow-md`): select menus and dropdown menus.
- **Dialog** (`shadow-xl`): modal dialogs over the scrim.

### Named Rules
**The Flat Panel Rule.** Panels, tables, stat strips, list cards and page sections have a hairline border and no shadow. A shadow is only for a floating layer or a draggable board card.

## Shapes

Corners are small and consistent. The base radius is 6 px (`--radius`). Panels, tables, the stat strip and dialogs use 6 px. Buttons, inputs, selects, nav items, quick views, board cards and the internal note use 4 px. Lozenges, tags and the badge use 3 px. Small inner chips use 2 px. Ad-hoc `xl` and `2xl` radii follow the base and are capped at 8 px and 10 px. Avatars, status dots and the switch are fully round.

Every surface edge is a 1 px hairline in Hairline gray. Inputs use the darker Field Edge stroke.

## Components

### Buttons
Compact and decisive.
- **Shape:** 4 px corners, 32 px tall, 12 px side padding (10 px with an icon), 14 px medium text, a 16 px icon with a 6 px gap. Small is 28 px with 13 px text. Icon buttons are 32 px square.
- **Focus:** a 2 px ring in the ring color with a 1 px offset.
- **Disabled:** solid Muted fill with Slate ink.
- **Outline:** Canvas fill with a Field Edge stroke. Hover fills with Hover Gray.
- **Secondary:** Muted-family fill. Hover fills with Hover Gray.
- **Ghost:** no fill. Hover fills with Hover Gray. Use it for icon buttons in the top bar.
- **Destructive:** Breach Red fill with white text.

### Status lozenge
A solid rectangle (3 px corners, 20 px tall, 6 px padding) with uppercase bold 11 px text in a lozenge color and white ink. Closed uses Muted with Slate ink and an inset Hairline ring. The text always names the status.

### Status control
In the issue details, the current status is a 32 px solid button in the lozenge color, 4 px corners, uppercase bold 12 px text and a chevron. It opens a menu with a status dot per item and a blue check on the current one. A person who cannot triage sees the lozenge at the same 32 px size.

### Priority and tags
- **Priority:** a glyph whose shape changes per tier (chevron down, equals, chevron up, double chevron up) beside the label. Urgent text is semibold red. The shape carries the tier, so color is never alone.
- **Tag:** a 20 px solid rectangle (3 px corners, 11 px medium text) in the user-chosen color, with ink from `readableInk()`.

### Inputs / Fields
- **Style:** Canvas fill, 1 px Field Edge stroke, 4 px corners, 32 px tall, 10 px side padding.
- **Error:** the border changes to Breach Red.
- **Search:** the global search rests on a Muted fill with a transparent border, changes to Hover Gray on hover, and changes to Canvas with a blue border on focus.

### Panels / Containers
- **Corner Style:** 6 px.
- **Background:** Canvas.
- **Shadow Strategy:** none (see The Flat Panel Rule).
- **Border:** 1 px Hairline.
- **Structure:** a 40 px header with a 13 px semibold title and a bottom hairline, then a body with 16 px padding.

### Tables and lists
Tables sit in a bordered 6 px container on Canvas. The header is a 36 px Muted band with uppercase 11 px semibold Slate labels. Cells use 12 px side padding. Rows divide with hairlines and fill with Hover Gray (issue list) or Muted (`Table` primitive) on hover. A selected row uses Hover Gray.

### Quick views
Above the issue list, a row of 32 px tabs with a tabular count. The selected view fills with Hover Gray and Navy Ink. Others are Slate and fill with Muted on hover.

### Stat strip (signature)
One bordered 6 px panel split into cells by 1 px hairlines (a 1 px grid gap over the Hairline color). Each cell is Canvas with 12 by 16 px padding: an uppercase 11 px label with a 14 px neutral glyph, a 24 px tabular value, and an optional 12 px hint. A linked cell fills with Hover Gray on hover and focus.

### Board card
A Canvas card with a hairline border, 4 px corners, 12 px padding and Card Lift. It shows the task ref, the title, a three-line summary, tags, the planned date and the assignee. Hover fills with Hover Gray. While dragging it tilts 1 degree and takes a larger shadow.

### Internal note
Internal notes in the timeline and the composer use the Internal Note surface (4 px corners, 10 by 12 px padding): a Muted-gray fill with an amber border, and a lock tag in Note ink with lozenge typography. The composer note mode uses the same fill with an inset Note border. Public replies stay on Canvas.

### Navigation
- **Rail:** Cool Rail fill. Items are 32 px, 14 px text with a 16 px icon and 4 px corners. Projects show a 12 px color square.
- **Hover:** a solid rail-accent gray fill.
- **Counts:** a 12 px medium Slate tabular number at the row end, never a filled pill. All counts sit in one column. In the collapsed rail, a 6 px dot in rail ink marks a row with a count.
- **Project rows:** on hover, a drag handle covers the color square and an options button appears at the row end. The row link itself never drags.
- **Collapsed:** a 48 px icon rail. It shows the logo mark, the icons and the project color squares. Every row shows its label in a tooltip.
- **Project tabs:** see Layout. A tab is a link with `aria-current="page"`, not a client-side tab, so each section keeps its own URL.
- **Mobile:** the rail becomes a sheet that the rail trigger opens.

### Dialogs
The dialog is Canvas with a hairline border, 6 px corners, 20 px padding (24 px from 640 px up) and the Dialog shadow, over a black scrim at 50%. The title is 18 px semibold.

## Do's and Don'ts

### Do:
- **Do** use the primary blue only for an action or a selection.
- **Do** use a neutral token with colored ink or a colored 1 px border where a state needs a background.
- **Do** keep controls at 32 px and small controls at 28 px.
- **Do** put table headers in a 36 px Muted band with uppercase 11 px Slate labels.
- **Do** show status as a solid uppercase lozenge with its label.
- **Do** pick tag ink with `readableInk()`.
- **Do** use tabular figures for keys, counts, times and stat values.
- **Do** use the note tokens for every internal-note surface.
- **Do** check every new screen in light and in dark.

### Don't:
- **Don't** use a translucent or low-opacity background or border. The modal scrim (`bg-black/50`) is the only exception.
- **Don't** add a shadow to a panel, a table, a stat strip or a list card. Card Lift is for board cards only.
- **Don't** use a radius above 8 px on a panel or 10 px anywhere except round avatars, dots and switches.
- **Don't** use a font family other than Google Sans.
- **Don't** use the primary blue for priority, state or decoration.
- **Don't** show state with color alone. Add a label or a glyph shape.
- **Don't** put an uppercase label above a page title.
- **Don't** use pastel colors for state.

# Dynamik Brand and UI Rules

> Source: `reference-brand-guide.pdf` (Dynamik Credit Solutions Brand Guide, November 2026). This file turns that guide into rules for the web app. Every screen, component, email and SMS must follow it. If a design need is not covered here, ask before inventing a style.

---

## 1. Logo

### Files

The master logo files sit in the project root. During project setup (`PHASES.md` item P1-02), copy them into `public/brand/` so Laravel can serve them. The app only ever loads logos from `public/brand/`, and those copies must be identical to the root masters.

| File | Use |
| --- | --- |
| `dynamik-logo-primary.png` | Full-colour lockup (symbol + DYNAMIK CREDIT SOLUTIONS) on white. Headers, login screens, statements, emails. |
| `dynamik-logo-primary.svg` | Vector primary lockup for headers. |
| `dynamik-mark-colour.png` | Full-colour symbol on white. Favicon source, small spaces where the name already appears. |
| `dynamik-mark-white-on-emerald.png` | White symbol on an emerald field. App icon, PWA icon, splash screen. |

The PNGs are 1080 x 1080 with padding. For headers, use the vector (SVG) master of the primary lockup from the brand files, trimmed to the artwork. Do not use the padded square PNG in a header bar.

### Rules

- **Primary lockup** on white for first introductions (public site header, login, statements).
- **Reversed lockup** (solid white artwork) only on an emerald background.
- **App icon:** the framed symbol, used where the app name already appears.
- **Over photographs:** place the logo on a solid white or emerald panel, never directly on the image.
- **Clear space:** at least x on all four sides, where x = 1/4 of the symbol height.
- **Minimum widths:** full lockup 180 px; solid symbol 24 px. Below 180 px, switch to the symbol.
- **Never:** stretch, squash, rotate, recolour, add shadows or effects, or substitute colours.

---

## 2. Colour

Only these colours carry the brand. Do not introduce new brand colours.

| Token | Hex | Use |
| --- | --- | --- |
| `--color-emerald` | `#00885A` | Primary brand colour. Primary buttons, links, active states, header bars, wordmark. |
| `--color-sky` | `#75D0FF` | Accent areas, highlights, illustrations, the upper half of the symbol. Never for text. |
| `--color-white` | `#FFFFFF` | Page backgrounds, open space, text on emerald. |
| `--color-ink` | `#10271F` | All body text on white or sky blue. |

### Functional colours (derived for the UI, not brand colours)

The brand guide has no colours for states, borders or errors. These are the only approved additions. Do not add others without asking.

| Token | Hex | Use |
| --- | --- | --- |
| `--color-emerald-dark` | `#00704A` | Hover and pressed state for emerald buttons and links |
| `--color-emerald-tint` | `#E6F4EE` | Selected rows, success backgrounds, subtle panels |
| `--color-sky-tint` | `#EAF7FF` | Information panels |
| `--color-ink-muted` | `#4A5F57` | Secondary text, captions, helper text |
| `--color-border` | `#D5DEDA` | Input borders, dividers, card outlines |
| `--color-surface` | `#F6F8F7` | Page background behind cards in the app |
| `--color-danger` | `#B42318` | Errors, overdue status, destructive actions |
| `--color-warning` | `#93370D` | Due-soon warnings (text), on `#FEF3E7` backgrounds |

### Contrast rules (WCAG AA)

| Pair | Ratio | Allowed for |
| --- | --- | --- |
| Ink on white | 15.8 : 1 | All text |
| Ink on sky blue | 9.2 : 1 | All text |
| Emerald on white | 4.5 : 1 | Text 16 px and up, buttons, links. Not for captions under 16 px. |
| White on emerald | 4.5 : 1 | Button labels and headings 16 px and up |
| Sky blue on white | 1.7 : 1 | **Never for text or icons that carry meaning.** Decoration only. |
| Muted ink on white | 6.9 : 1 | Captions and helper text |

Status is never shown by colour alone. Pair it with a word ("Overdue", "Paid") or an icon with a label.

### Tailwind v4 theme

```css
@import "tailwindcss";

@theme {
  --color-emerald: #00885A;
  --color-emerald-dark: #00704A;
  --color-emerald-tint: #E6F4EE;
  --color-sky: #75D0FF;
  --color-sky-tint: #EAF7FF;
  --color-white: #FFFFFF;
  --color-ink: #10271F;
  --color-ink-muted: #4A5F57;
  --color-border: #D5DEDA;
  --color-surface: #F6F8F7;
  --color-danger: #B42318;
  --color-warning: #93370D;

  --font-sans: "Open Sans", system-ui, sans-serif;

  --radius-sm: 6px;
  --radius-md: 10px;
  --radius-lg: 16px;
}
```

Do not use Tailwind's default palette classes (`bg-blue-500`, `text-gray-700`, `bg-green-600` and so on) anywhere. Use only the tokens above.

---

## 3. Typography

- **Font:** Open Sans only. Bold (700) for headings, Regular (400) for body. SemiBold (600) is allowed for button labels and table headers.
- **Self-host the font** (e.g. `@fontsource/open-sans`, approved for this project). No Google Fonts CDN link.

| Role | Screen size | Weight | Example |
| --- | --- | --- | --- |
| Page title | 40 px desktop, 28 px mobile | Bold | Your loans |
| Section heading | 28 px desktop, 22 px mobile | Bold | Repayment history |
| Card or panel heading | 18 px | Bold | Next repayment |
| Body | 16 px | Regular | Track your repayments in one place. |
| Caption | 14 px | Regular, muted ink | Updated today |
| Amount (hero) | 32 px | Bold | ZMW 2,500.00 |

- Line height: 1.5 for body, 1.2 for headings.
- Never set body text below 16 px or captions below 14 px.
- Use tabular figures (`font-variant-numeric: tabular-nums`) for all amounts and tables.

---

## 4. Copy and punctuation rules

These apply to every heading, label, button, message, email and SMS in the app and website.

### Headings

- Write headings as plain, normal words. **Sentence case in the app** ("Your loans", "Repayment history", "Apply for a salary advance").
- Public website section headings use the company profile headings, converted to sentence case, exactly as written in `CONTENT.md`.
- A heading is one phrase. No subtitles joined by punctuation.

### Banned punctuation and symbols in UI copy

| Banned | Example of what not to do | Write instead |
| --- | --- | --- |
| Em dash (Unicode U+2014) | A long dash joining "Fast loans" and "when you need them" | Fast loans when you need them |
| En dash (Unicode U+2013) used as a dash or in ranges | A short dash after "Apply", or "1 to 12" written with a dash | Apply. It's quick. |
| Colon in a heading | Loans: your options | Your loan options |
| Semicolon | Latest payslip; NRC copy | Use a list, or "Latest payslip and NRC copy" |
| Pipe or bullet dot as a separator | Loans \| Repayments, Loans · Repayments | Separate items in the layout instead |
| Arrows and decorative symbols | Apply now →, ✓ Approved | Apply now, Approved |
| Ellipsis for suspense | Loading... in headings | Loading (spinner with label is fine) |
| Exclamation marks | Approved! | Your advance is approved. |
| Emoji | 🎉 Funds sent | Funds sent |
| ALL CAPS sentences | YOUR LOAN IS OVERDUE | Your loan is overdue |
| Slash phrases | and/or, payroll/direct | payroll deduction or direct settlement |

Ranges use the word "to": "1 to 12 months", "2 to 5 business days", never a dash between the numbers.

### Voice

- Address the borrower as "you". Refer to the company as "Dynamik" or "we".
- Calm, clear and respectful. Reminders name the amount and the date, with no pressure words ("urgent", "final warning", "act now").
  - Good: "Your next repayment is ZMW 750.00, due on 25 December 2026."
- Plain language. Spell out terms on first use: "Know Your Customer (KYC)", "Memorandum of Understanding (MOU)".
- No vague marketing phrases ("unlock your potential", "seamless experience", "next-level").

### Buttons and actions

- Start with the verb, sentence case: "Apply for a loan", "Repay loan", "Upload payslip", "Approve advance".
- Never "Submit", "Click here", "OK" on their own. Say what happens.
- Destructive actions name the thing: "Decline application", not "Confirm".

### Numbers, money and dates

| Item | Format | Example |
| --- | --- | --- |
| Money | `ZMW` + space + comma thousands + 2 decimals | ZMW 2,500.00 |
| Percentages | Number + % | 40% of net pay |
| Dates in text | Day Month Year | 25 December 2026 |
| Dates in tables | DD MMM YYYY | 25 Dec 2026 |
| Times | 24-hour, Africa/Lusaka | 14:30 |
| Phone | +260 and grouped | +260 962 663 638 |

Always put a plain-language label next to every amount ("Outstanding balance", "Amount due", "You receive").

---

## 5. Layout and components

### App screens

- **Borrower dashboard leads with the outstanding balance and the next repayment** (amount and date), then the action to repay, placed directly next to the amount it applies to.
- Mobile-first. Design at 360 px wide first, then scale up. Side gutters 16 px on mobile, 24 px on desktop.
- One primary action per screen. Keep it beside the heading when space permits and below it on phones.
- Group a title with its short introduction using `PageHeading`. Use 16 px of padding inside standard panels on phones and 24 px on larger screens.

### Portal navigation

- From 1024 px, staff see a collapsible sidebar grouped by task. Filter links by permission before grouping. Show the active section on detail pages and keep a route back to the parent list.
- Employer and borrower portals keep their shorter menus in one row. Keep the full account name and log out action available in the account menu.
- Below 1024 px, use a labelled menu button and a modal drawer. Keep the same permitted links and account actions. Escape closes the drawer and returns focus to its trigger.

### Spacing and shape

- 4 px base grid: use 4, 8, 12, 16, 24, 32, 48, 64.
- Radius: 6 px (inputs, small chips), 10 px (buttons, cards), 16 px (large panels, modals). No other radii.
- Shadows: at most one soft shadow level for raised cards and menus. No glow effects.

### Buttons

| Type | Style |
| --- | --- |
| Primary | Emerald fill, white SemiBold label, hover emerald-dark |
| Secondary | White fill, emerald border and label |
| Destructive | Danger fill or danger outline, white or danger label |
| Disabled | Border colour fill, muted ink label, no hover |

- Minimum touch target 44 x 44 px.
- Every async button shows a loading state with a spinner and keeps its width, and is disabled while working.

### Forms

- Label above every input. Never use placeholder text as the label.
- Helper text in muted ink under the input. Errors in danger colour under the input, with the field outlined in danger.
- Error messages say what to do: "Enter a 9-digit NRC number in the format 123456/78/9."
- Money inputs show "ZMW" as a fixed prefix and accept digits and one decimal point only.
- Use a fixed % suffix for rate fields. Include units in accessible labels. Associate field errors with their controls.
- Stack related form actions on phones in the same order as the keyboard sequence. Keep cancellation distinct from a destructive action.

### Pricing

- Lead with the rates active today in Lusaka. Identify inherited default rates on employer pages. Show the next scheduled change first and put earlier versions in a closed history section.
- Keep the form closed until staff choose to add pricing. Show the selected start date and a comparison with the active rates before saving. Editing and cancellation must leave existing versions unchanged.
- Staff must be able to correct invalid entries without starting again. The server validates and saves the final values.

### Tables and lists

- Use `ResponsiveTable` for tabular records. With less than 54 rem of available container width, each row becomes a labelled card. Keep column headers accessible, retain totals and render each action once.
- Keep dates, amounts and badges legible. Let long names and references wrap. Keep every field visible without sideways scrolling.
- For long status lists, show the active value on the closed filter and offer all choices in a single control. Keep a clear way to return to all records.
- Right-align amounts. Tabular figures.
- Status shown as a labelled badge (Active, Overdue, Repaid, Declined) using emerald-tint, sky-tint, danger or neutral backgrounds with ink text.
- Data-heavy pages show skeleton loaders, not blank space or a spinner over the whole page.

### Motion

- Only purposeful motion: state changes, page transitions, loading.
- Duration 150 to 250 ms, easing `cubic-bezier(0.2, 0, 0, 1)`.
- Hover lift at most 2 px. Respect `prefers-reduced-motion`.

### Icons

- One icon set only (Lucide). Stroke icons, sized to match the text next to them (16 px with body, 20 px with headings).
- Icons support text, never replace it.

---

## 6. Website and app imagery

- Use real photography of Zambian people and settings when available. No generic stock of foreign cities or currency.
- No images of cash piles, money bags or coins.
- The sky blue and emerald curve of the symbol may be used as a decorative shape. Do not redraw the logo itself.

---

## 7. Emails, SMS and documents

- **Emails:** primary lockup top left on white, ink text, emerald buttons, footer with the company name, address and contact details from `CONTENT.md`.
- **SMS:** sender ID `DYNAMIK`. Plain sentences. No links to anything except `dynamik.co.zm`. No NRC, account numbers or full balances beyond the amount due.
- **PDF statements and letters:** primary lockup top left; date, subject and text aligned to its left edge, as in the brand guide letterhead.

---

## 8. Review checklist for every screen

- [ ] Check 360, 390, 430, 768, 1024 and 1440 px widths with empty and populated data. Check long names, large amounts and validation errors.
- [ ] No clipped content, overlapping actions, wrapped navigation rows or horizontal scrolling in record lists. Check staff screens with the sidebar open and closed.
- [ ] Tab through the controls. Check visible focus, accessible names, the active section, Escape and focus return. Test a restricted role.
- [ ] Check pricing on either side of Lusaka midnight, including a scheduled employer override, review, cancel and error recovery when applicable.
- [ ] Only brand and approved functional colours; no default Tailwind palette.
- [ ] Open Sans, type scale followed, nothing below 14 px.
- [ ] Headings in plain sentence case; no em dashes, colons, semicolons, pipes, arrows, emoji or exclamation marks.
- [ ] Every amount formatted as ZMW 0,000.00 with a plain label.
- [ ] Buttons start with a verb and show a loading state.
- [ ] Contrast meets the table in section 2; sky blue never used for text.
- [ ] Logo loaded from `public/brand/` (copied unchanged from the root masters), correct version, clear space kept.
- [ ] Copy matches `CONTENT.md` wherever it describes the company or products.

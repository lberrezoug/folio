**What it is for**

Giving your quotes, proformas, invoices and credit notes the look you want (logo, colour, order of the blocks, text size), without changing what they say. A layout changes the **presentation only**: billed amounts, client details and legal mentions always stay on the document.

**Steps**

1. Menu **Settings > Document layouts**, create button. Give it a name and choose a **starting style**: **Default** (the style used when you choose nothing: logo on the left, your details aligned right in the top margin of the first page), Variant 1, Variant 2, Variant 3 or **Free** (see "Drawing your own page" below).
2. Adjust the options. Each list starts with "As in the style", which keeps the look of the chosen style:
   - **Presentation**: colour (empty = the colour of your identity settings), logo position and size, line numbers, signature box on quotes, footer text.
   - **Header**: tick or untick the activity, address, phone, e-mail and website, and change the **label** in front of the phone, e-mail, website, auto-entrepreneur card and NIF (for example "AE card" or "Tax no."). Empty label: the usual one. The name, the card number and the NIF are always printed.
   - **Stamp and signature**: position (no stamp, bottom left, centre or right of the document) and size. The image itself is chosen in **Settings > Identity**.
   - **Block layout**: alignment of the contact details, title and dates, number inside or beside the title, client block position and label, dates as a table, amount in words beside or below the total, order of payment and mentions.
   - **Page**: text size, margins, spacing and width of the description column.
3. The **preview** on the side updates as you change an option. It shows a fictitious document: nothing is saved and no number is used. Choose the document type and the language to check each case.
4. In "Default for", tick the types that should use this layout (quote, proforma, invoice, credit note). There is **one default layout per type**: choosing it here removes it from the previous one.
5. To use another layout on a single document, open the quote, proforma, invoice or credit note and click **Layout**, then choose it ("Default layout of the type" to go back). The PDF and the e-mails follow this choice. Issued and locked invoices can be changed too: only the look changes, and the choice is recorded in the activity log.
6. To start from an existing layout, use **Duplicate** in the list, then edit the copy.

**Drawing your own page (Free style)**

With the **Free** style you place every element yourself on one A4 page, instead of choosing options. It needs a computer screen: on a small screen the editor is replaced by a message.

1. Pick a **starting point** (Blank page, Letter or Banner) or keep the blank page. A starting point replaces the whole page; Ctrl+Z brings the previous one back. **Restore the opened version** goes back to the page as it was when you opened the layout.
2. **Add an element** with the toolbar: text, data field (client name, subject, issuer details, etc.), logo, **stamp / signature** (the image of Settings > Identity, placed to the millimetre), horizontal or vertical line, rectangle. There is always exactly one **lines table** and one **totals** element.
3. Drag an element to move it and its handles to resize it. Arrow keys move it (Shift: 5 mm, Alt: resize), Delete removes it, Ctrl+Z / Ctrl+Y undo and redo. The **grid** snaps positions; type exact values in **Position and size (mm)**.
4. **Look of the element**: font, size, bold, italic, alignment, line spacing, text color, background, border. **Reset the look** goes back to the defaults. The page margins are set under **Page margins (mm)**.
5. The preview and the PDF use the real document: the lines table starts where you put it and continues on the next pages when there are many lines; what you place below it follows the last line. Elements placed entirely in the top or bottom margin are repeated on every page.

Some elements are **required** (document number, legal mentions, totals, lines table): they cannot be removed, and the layout cannot be saved if they would be unreadable, hidden under another element or cut off. The **Checks** panel lists these blocking points and other warnings (text that does not fit its box, overlaps, an element crossing a margin, low contrast); click one to show the element. The checks use the longest texts of the four documents in both languages.

**Pitfalls**

- Only the owner creates and edits layouts; the "Layout" button of a document is open to whoever can edit that document, even when it is locked.
- A layout is **not frozen** when a document is issued: if you edit it later, already issued documents print with the new look the next time the PDF is generated.
- Deleting a layout does not touch any content: the documents that used it go back to the default layout of their type, or to the original look if there is none.
- With a large text size, wide margins and airy spacing, a short document can spill onto a second page. Choose a smaller size or narrower margins to keep it on one page.
- No HTML or CSS can be entered: the options are closed lists.
- Free style: the page is stored as validated data, never as HTML. Texts are printed as typed; there are no custom fields beyond the list offered, and the page is edited on a computer only.
- Free style: text that is wider than its box is cut off in the PDF, and the width on screen can differ by about 1 % from the PDF. Leave a little room and read the warnings.
- The stamp and the signature are a **single PNG image with a transparent background** (Settings > Identity): without a transparent background, it hides what is under it. It is re-encoded when saved and shrunk if it is very large.
- The stamp is printed **at the end of the document**, after the signature box of a quote. If there is not enough room on the page, it moves alone to the next page: choose a smaller size, or narrower margins. In the Free style, place the element exactly where you want it.
- **Identity text size** and **identity line spacing** set the block of contact details in the header: "Reduced" and "Much reduced" by default; choose "Normal" for both to get the old look. The first line (your name) is set in **Settings > Identity**, "Name shown at the top of documents" field.  **Logo against the text** chooses between the top (as on letterhead paper) and the centre.

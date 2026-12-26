# Zingira Canopy

WordPress plugin for Seedling to Canopy, Zingira Pesa's youth mentorship programme (My Canopy at zingirapesa.com/canopy/).

- Plugin source: this folder
- Installable zip: `dist/zingira-canopy.zip` (version 1.6.3)

## 1.6.0

- **Partners and supporters**: managed in My Canopy (Partners tab). Each entry has a logo, name, type, link, one line, an internal note, an order and a visibility switch. Drafts and unconfirmed entries can never be shown publicly. Public strip: `[canopy_partners]` (attributes `title`, `intro`, `type`) or the "Canopy partners and supporters" block. Ships with two hidden drafts (Pentarch Communications, Atacama Consulting) for a manager to check and switch on.
- **Events**: webinars, clinics, field days, demo days and external events; online, in person or both; time zone per event (members see their own local time); venue or join link; registration in My Canopy, on WhatsApp or by form link; places; audience (mentees, mentors, public); draft and cancelled states; a WhatsApp invitation to share. Members save a place; the join link is shown only to those coming. Managers mark attendance after the event. Public list: `[canopy_events]` (attributes `title`, `limit`, `empty`) or the "Canopy upcoming events" block.
- **Report**: "Attended an event" in the mentee journey, an events table, and events attended per mentee in the CSV.
- **My Canopy**: a section menu on phones (no sideways scrolling), mentees get an Events tab and a next-event line on their home page, session tools fold away on People and My mentees cards, and links such as `/canopy/#events` open the right screen.

## 1.6.1

- The public `[canopy_events]` and `[canopy_partners]` output is now a full page section that matches the zingirapesa.com rhythm: 1240px container, the same section padding at each breakpoint, a four-dot eyebrow and a left-aligned heading with a gold italic close, and the lead on the right. Two sections placed together share one band with a hairline between them.
- New attributes on both: `eyebrow`, `intro`, and `empty` (a designed empty state with a single action). Put `|` in `title` to choose where the gold part starts.
- Events show as two-column cards, or one wide row when there is a single event; partners show as a logo grid (six per row on desktop, two on phones).

## 1.6.2

- Accessibility pass: buttons, WhatsApp buttons, status badges, gold heading words on light cards, locked steps and the certificate seal now meet WCAG AA contrast; every tap target in My Canopy is at least 34 px (header logo, log out, close buttons, folding sections, chips, tick boxes, inline action links); the certificate sheet can be scrolled with the keyboard.
- Copy: "cohort code" is used throughout (was "group code" and "join code" in places); the report heading reads "Mentee progress"; the certificate names the programme as "Seedling to Canopy".

## 1.6.3

- Certificates: the page now fits the whole A4 certificate on a phone screen (it still prints at full A4 size on one page). A "Verified certificate" line gives the holder's name, issue date, pathway and certificate ID, for employers and sponsors who open the link. The holder also gets an "Add to LinkedIn" button that pre-fills LinkedIn's certification form.
- Sign-in: logging in with a password stops the choose-a-password screen from appearing again. Members who signed in only through their personal link see "choose a password" in the "Keep My Canopy handy" card, instead of being told to use a password they do not have. When the password screen is opened later, it no longer says "Step 1 of 2".
- Report: a "Print or save as PDF" button with a clean print layout (no navigation or buttons), and the date of the figures under the heading.

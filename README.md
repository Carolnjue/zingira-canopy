# Zingira Canopy

WordPress plugin for Seedling to Canopy, Zingira Pesa's youth mentorship programme (My Canopy at zingirapesa.com/canopy/).

- Plugin source: this folder
- Installable zip: `dist/zingira-canopy.zip` (version 1.6.0)

## 1.6.0

- **Partners and supporters**: managed in My Canopy (Partners tab). Each entry has a logo, name, type, link, one line, an internal note, an order and a visibility switch. Drafts and unconfirmed entries can never be shown publicly. Public strip: `[canopy_partners]` (attributes `title`, `intro`, `type`) or the "Canopy partners and supporters" block. Ships with two hidden drafts (Pentarch Communications, Atacama Consulting) for a manager to check and switch on.
- **Events**: webinars, clinics, field days, demo days and external events; online, in person or both; time zone per event (members see their own local time); venue or join link; registration in My Canopy, on WhatsApp or by form link; places; audience (mentees, mentors, public); draft and cancelled states; a WhatsApp invitation to share. Members save a place; the join link is shown only to those coming. Managers mark attendance after the event. Public list: `[canopy_events]` (attributes `title`, `limit`, `empty`) or the "Canopy upcoming events" block.
- **Report**: "Attended an event" in the mentee journey, an events table, and events attended per mentee in the CSV.
- **My Canopy**: a section menu on phones (no sideways scrolling), mentees get an Events tab and a next-event line on their home page, session tools fold away on People and My mentees cards, and links such as `/canopy/#events` open the right screen.

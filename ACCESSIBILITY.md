# Accessibility

A garage's staff and customers include people who use a keyboard instead of
a mouse, a screen reader, a magnified screen or voice control. They also
include a technician with greasy gloves holding a phone in a dark bay, and a
customer opening an estimate on an old handset in bright sun. The system
should work for all of them.

This page says what we aim for, what is in place, what is known to be
missing, and how to help.

## What we aim for

The goal is level AA of the
[Web Content Accessibility Guidelines (WCAG) 2.2](https://www.w3.org/TR/WCAG22/).

**We do not claim to meet it yet.** The application has not had a formal
accessibility audit, and it has not been tested by people who rely on
assistive technology every day. The lists below come from reading the code
and using the screens. Treat them as honest notes, not as a certificate.

The pages customers see come first: online booking, estimate and invoice
pages, and the customer portal. A customer cannot choose which garage
software their garage uses, so those pages must not shut anyone out.

## What is in place

- **Page structure.** Each page declares its language and has a main
  region, a labelled navigation region and headings in order.
- **Keyboard focus.** Every link, button and field shows a clear outline
  when reached with the keyboard.
- **Form labels.** Fields have a visible label that is tied to the field, so
  a screen reader announces it and a click on the label selects the field.
  Hints and error messages appear as text next to the field.
- **Works without JavaScript.** Forms and navigation are ordinary HTML.
  Scripts add convenience on top.
- **Menus and tabs.** The navigation menus report whether they are open and
  close with Escape. Tabs use the standard roles and arrow keys.
- **Small screens.** Every staff and customer page works on a phone, and can
  be zoomed.
- **Images.** Photos and the customer's signature have a text description.
  Charts and the vehicle diagram have a label, and each bar in a chart
  carries its own value.
- **Status in words.** Job stages, late jobs and overdue invoices are
  written out, not shown by colour alone.
- **Motion.** There are no animations that play on their own. Smooth
  scrolling is turned off for people who ask their device to reduce motion.
- **Busy state.** A button that has been pressed is marked as busy while the
  form is sent.

## Known gaps

These are real limits today. Each one is a good first contribution.

| Where | Problem | What to do meanwhile |
|-------|---------|----------------------|
| Every page | There is no "skip to content" link, so keyboard users tab through the whole menu on each page. | None. |
| Workshop board | Moving a job between columns is done by dragging, which needs a mouse. It does not work from the keyboard, and it is unreliable on touch screens. | Open the job card and use the stage button or **Other stage**. This does the same thing. |
| Check-in, damage diagram | Marks can only be placed by clicking or tapping the diagram. A screen reader user cannot tell where a mark is. | Describe the damage in the **Notes** field and attach photos. |
| Check-in, signature | The signature is drawn with a finger, pen or mouse. There is no other way to record the customer's agreement. | None. |
| Forms | Error messages and hints are next to the field but are not linked to it in the code, so a screen reader may not read them when the field is focused. Fields with an error are not marked as invalid. | Errors are also visible as text after the form reloads. |
| Colour contrast | Text and background colours have not been measured against the AA contrast ratios on every screen. | Use the browser's zoom or a high-contrast mode. |
| PDF documents | Invoices, estimates and statements as PDF are not tagged for screen readers. | The same document is available as a web page. |
| Charts | Reports show some figures as charts. Not every chart has been checked for a matching table of the same numbers. | Export the report as CSV. |
| Language | The interface is in English only and laid out left to right. Wording on documents can be changed in Settings, but the screens cannot be translated yet. | None. |
| Testing | There are no automated accessibility checks in the test suite. | None. |

If you find a problem that is not in this table, please report it.

## Reporting a problem

Open an
[issue](https://github.com/jamalnasir/garage-management-system/issues) and
put "Accessibility" in the title. Tell us:

- Which page, and what you were trying to do.
- What happened, and what you expected.
- Your browser and device.
- Any assistive technology you use, for example NVDA, JAWS, VoiceOver,
  TalkBack, a screen magnifier or voice control, if you are happy to say.

Do not include real customer data in screenshots.

An accessibility problem that stops someone from finishing a task, such as
approving an estimate or paying an invoice, is treated as a bug, not as a
feature request. If you cannot use GitHub, write to the email address on the
[maintainer's GitHub profile](https://github.com/jamalnasir).

## Checklist for contributors

Go through this before opening a pull request that changes a screen. You do
not need special tools for most of it.

**Keyboard**

- [ ] Put the mouse away. Can you reach and use everything with Tab,
      Shift+Tab, Enter, Space and the arrow keys?
- [ ] Can you always see where the focus is? Do not remove the outline.
- [ ] Does the focus move in the order the page reads?
- [ ] Anything that can be dragged, drawn or hovered also has a button, link
      or field that does the same thing.

**Structure**

- [ ] Use the right element: `<button>` for an action, `<a>` for a link,
      `<table>` with `<th>` for data, headings in order. Do not build a
      button out of a `<div>`.
- [ ] Every field has a visible `<label>`. Use the `<x-field>` component,
      which does this for you. A placeholder is not a label.
- [ ] Buttons that show only an icon or symbol have a text name.
- [ ] Images that carry information have `alt` text. Decorative images have
      `alt=""`.
- [ ] Add ARIA attributes only when plain HTML cannot say it, and keep them
      true when the state changes.

**Seeing and reading**

- [ ] Text has a contrast of at least 4.5 to 1 against its background, or
      3 to 1 for large text and for the edges of fields and buttons. Check
      with the browser's developer tools.
- [ ] Nothing is shown by colour alone. A red amount also has a word or a
      sign.
- [ ] The page works at 200% zoom and on a screen 320 pixels wide, without
      scrolling sideways. Wide tables may scroll inside their own box.
- [ ] Buttons and links are big enough for a thumb: at least 24 by 24
      pixels, and larger on workshop screens.
- [ ] Wording is plain. Error messages say what went wrong and how to fix
      it.

**Behaviour**

- [ ] The form still submits with JavaScript turned off.
- [ ] Nothing moves, flashes or disappears on a timer. Respect
      `prefers-reduced-motion` for any animation.
- [ ] After an action, the user is told the result in text on the page.
- [ ] Nothing depends on a time limit the user cannot extend.

**If you can**

- [ ] Run a checker such as the Lighthouse tab in Chrome or the axe browser
      extension, and fix what it finds. A clean result does not prove a
      page is accessible, but it catches common mistakes.
- [ ] Try the page with a screen reader. NVDA on Windows, VoiceOver on
      macOS and iOS, and TalkBack on Android are free.

Say in the pull request what you checked. If your change fixes one of the
known gaps, remove its row from the table above.

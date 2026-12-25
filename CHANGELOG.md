# Changelog

## 1.0.2-beta

- The preview of a GIFT import works again. It ended with an error for every file.
- Figures such as "16 errors" open the list of exactly these questions. The list was empty when they were outside the default
  category of the bank.
- The inspector opens for questions with statistics whose answers contain a "<" sign. Review comments, alternative texts and notes in
  reminders may contain it too.
- Alternative texts and variant values keep amounts such as "$15", and values of variants are written as text, not as HTML.
- "Create variants" is no longer left disabled when an older check of the table finishes last.
- Names with characters such as `&` are shown correctly.
- Layout: the coverage grid shows its colours, Bloom labels and the "General" label have enough contrast, and the button that
  removes a row is large enough for a finger.

## 1.0.1-beta

- Security: the live preview of the Variant Studio writes the values of a table as plain text. Quotes in a value can no
  longer add attributes to the previewed question.
- The review bulk action is offered only to people who can edit questions. For others it was shown but refused.

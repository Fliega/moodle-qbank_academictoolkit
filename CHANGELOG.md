# Changelog

## 1.0.3-beta

- The coverage matrix, the readiness figures and the checks count only the questions of the bank list. The gaps of a Cloze
  question were counted as questions of their own, so a bank with Cloze questions looked larger and less covered.
- A new Cloze question that is started from a cell of the matrix gets the outcome and Bloom level of the cell. Its first gap
  took them before.
- Descriptions of learning outcomes keep texts such as "p<0.05". The first "<" cut the whole list after it when the settings
  were saved. Outcomes that were lost have to be entered again.
- Settings and blueprints of banks in deleted courses are removed by the task "semester hygiene". They stayed in the database.
- The preview of an import looks for duplicates much faster in large banks: 200 questions against a bank of 2,000 take less
  than a second instead of eight. Texts with a "<" are compared in full.
- The rules of a blueprint stay on the page when the check of the bank fails, for example after the session has ended. A
  double click no longer creates a blueprint twice.
- The overview, the exam assembler and the Variant Studio no longer scroll sideways on phones, and text on coloured buttons is
  readable in dark mode.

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

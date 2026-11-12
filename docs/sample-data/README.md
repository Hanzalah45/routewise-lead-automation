# Made-up lead files

Three made-up businesses for trying `/leads/reply-check` (Leads > Import or export > Check reply speed from a file). The names, dates and values are invented.
They are made by `tests/Support/FakeLeadFile.php`, which also remembers the true answer, so the automated tests can prove the page counts correctly.

| File | Rows | Date style | Counted | Never replied | Typical wait | Waited over a day or never | Value of those |
|---|---|---|---|---|---|---|---|
| fake-clinic-march.csv | 300 | 04/03/2026 17:09 (day first) | 293 | 29 | 41 min | 51 | 78,550 |
| fake-home_services-march.csv | 220 | 2026-03-04 17:09 | 213 | 54 | 10 h 31 min | 103 | 164,350 |
| fake-agency-march.csv | 150 | 4 Mar 2026 5:09 PM | 147 | 16 | 14 h 52 min | 59 | 72,950 |

Rows left out on purpose (a missing or unreadable arrival date, a reply dated before the lead) are the difference between rows and "counted".
Values are written in mixed ways ("$1,200", "Rs 15,000", "TBD") to check that the page copes. Day-first dates: leave "A date like 03/04/2026 means" on day first.

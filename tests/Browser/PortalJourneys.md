# Portal and public website checks

Use a local test database, fictional employees at two different employers, a fake SMS gateway and the array mailer. Keep the payment provider disconnected. Never use a real wallet or send money during these checks.

## Usability walkthrough

Let a person familiar with the role try each task without coaching. Start each person on the home page for their role. Read the task aloud without naming the control. Record their first click, time to reach the right page, places where they backtrack and whether they can explain who acts next. Ask them to stop before any irreversible action. Use only anonymous observations.

| Role | Task | What to look for |
| --- | --- | --- |
| Visitor | Find out what you would receive and repay on a salary advance of ZMW 1,000. | Can they find the estimator, distinguish the two amounts and tell an estimate from an offer? |
| Borrower | You accepted the offer. Check where the money will go and what you will repay. | Can they find the payout without opening settings, recognise the number, find the fees and leave the review without requesting money? |
| Employer | A new employee joined and another employee has requested an advance. Find both cases. | Can they distinguish confirming employment from reviewing a request and confirming deductions? |
| Loan officer | Find the oldest advance that needs review. Explain why it was flagged. | Can they find the failed check and supporting documents before deciding? |
| Administrator | Find the employer applications that need attention and the number of active employers without a portal user. | Can they separate their own work from the team's workload? |
| Accounts | Locate a waiting payment. Explain the name check and the receipt required to record payment. | Can they explain the difference between sending funds and recording a payment? |

## Payout regression checks

1. With an accepted offer and no number, add a test number from the dashboard. Saving should return to the selected advance even with multiple eligible advances. Repeat after a failed payout. The borrower should see the network and last three digits only.
2. With an outstanding repayment and an accepted offer, verify the next repayment is first. Use the adjacent payout shortcut and verify the amount, destination, fee, total and dates match the selected offer. Try both repayment methods.
3. Open the payout review using the keyboard. Escape and **Go back** must preserve focus and produce no POST. Confirm once with a delayed response. The submit control must disable and repeated taps must leave a single payout in the queue.
4. Interrupt the connection after submission. Check that **Check payout status** reloads the advance. A pending request should not offer another payout or a way to replace its number. A suspended account should not offer payout.
5. In Accounts, try a mismatched name and read the consequences before confirming. Cancel first, then verify the failure using synthetic records. Test a matching name separately. Before recording, compare the review with the test reference, payment date, recipient and amount. Confirm that the count decreases after recording.
6. Check the employer sees only their own pending employees and requests. Switch task lists with a half-written reason, then return to it. Check an empty queue and an account with reports only. Direct pages must enforce the same permissions as before.

## Devices and motion

Repeat at 320, 360, 390, 768, 1024 and 1440 px and on an entry-level Android phone. With CPU throttling, check that controls work during transitions. With reduced motion enabled, verify no optional entry movement, spin or progress animation plays. Check for clipped controls and horizontal scrolling at 200% zoom.

Follow **Estimate your repayment** from Home. Check the form scrolls into view, changing an input clears the old result and the registration action appears alongside a fresh result. Check mobile login leads to the correct portal on Home and Employers. Continue with [public site regression checks](PublicSite.md).

# Public site regression checks

Use a local build with a test database and synthetic inputs. Run `node --test tests/Frontend/*.test.mjs` with Node 22.18 or later for the request lifecycle. Run `./vendor/bin/pest tests/Feature/PublicSite tests/Unit/PublicImagesTest.php` for the server responses and image variants.

## Estimator

1. On a 390 px screen, follow **Estimate charges** and submit the empty form. Focus should reach Amount. Check that each field points to its own error with `aria-describedby`. Payday should keep its helper text as well.
2. Enter 1000, choose a two-month term and payday 25. Calculate, then compare every displayed amount and the date with the response to `/salary-advances/estimate`. Repeat with Enter from the amount field on a 320 px screen. Both totals should be visible.
3. Recalculate between edits. Change the amount, term, payday and repayment method separately. Each change should remove the previous figures immediately. Changing back should leave them blank.
4. Choose Direct settlement in the comparison. The form should retain the amount and ask for a date. Calculate and change the date. Check the results clear and the single-payment quote omits monthly repayment. Change the method in the form and check that the comparison follows.
5. Delay a successful reply. Edit the amount while the request is pending and submit the new value. Release the first reply last. Only the second result should be visible. Repeat with a delayed validation error and a failed request. Check that retry works.

## Wide photography and reading order

- On every public introduction, resize from 1024 px to 390 px and back. On phones and tablets the photograph should reach both edges above the text. Check the sky-blue curve clears faces, especially on the group photographs. On larger screens check the title, description and actions stay readable against the dark part of the scene.
- On Home, check the primary action opens borrower registration and **See our loans** jumps to the two product links. On How to apply, check **Log in** is still keyboard accessible after **Create your account**.
- On Salary advances, check **Estimate charges** jumps directly to the form. After calculating, switch the method in the comparison above the form. The required document button must stay in place, even when the totals disappear.
- On Contact, verify both phone numbers and the email are visible at 390 by 844 px and remain separate links.

## Layout and input

- Review Home, Salary advances, Collateral-backed loans, How to apply, Employers, Contact, Responsible lending and About us. Use 320, 360, 390, 430, 768, 1023, 1024, 1366 and 1440 px, plus a tall 1366 by 1900 viewport. Check text wrapping, horizontal overflow and the transition across 1024 px.
- Compare like-for-like product rows on desktop. On phones switch both pairs of options and check the document button stays in place. Confirm that each sheet shows only the relevant list. Use the close button, Escape and a tap on the backdrop. Check focus returns to the button.
- Tab through each desktop menu. Escape returns focus to the trigger. Leaving the group closes the list. Open the phone menu and resize to desktop. Confirm the drawer stops trapping focus.
- Check the borrower and employer account links separately, including registration pages. Collateral enquiries lead to Contact. Check both phone links and the email link across the full row without placing a call or sending email.
- Use Enter and Space on each responsible lending question. All answers must be reachable in order. Application steps must remain still on hover.
- Repeat touch interactions with a slower CPU and reduced motion. On an entry-level Android phone check quick taps, slower connections, keyboard dismissal, scrolling, and opening and closing the document sheet. Verify that the first action is usable immediately and that motion preferences disable optional transitions.

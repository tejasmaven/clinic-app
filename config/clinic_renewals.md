# Clinic renewal setup

Import config/clinic_renewals.sql into the same database configured for the app.
The migration creates separate renewal tables and is safe to import again.
It does not change patient payments or existing renewal records.

Sign in as Super Admin and open Clinic Renewal in the admin menu.
Record the offline payment amount (INR), collection date, payment method,
optional reference/notes, and the next due date. Confirm receipt before saving.
There is one renewal schedule per clinic installation, shared by all Admin users.
The first recorded payment establishes that schedule.

Only Super Admin can access the payment page or submit updates.
Saving a payment and changing the due date occur in one transaction.
Existing entries remain in the history; the screen displays the latest 100.
Concurrent changes require reloading, and repeated submissions are deduplicated.
No online payment is processed.

Admin users see the reminder through the shared page header from seven calendar
days before the next due date. It changes to due today and then overdue, and
continues until Super Admin records another payment with a future due date.
Dates use Asia/Kolkata. The reminder appears on the next page load; no scheduler,
email, or access restriction is involved. Other roles do not see the reminder.

Manual acceptance checks after importing:
1. Super Admin can record a payment and see its history entry and next due date.
2. An Admin cannot open or submit the renewal page.
3. With a due date seven days away, Admin sees the notice on different pages.
4. With a date eight days away, no notice appears.
5. Re-submitting the same payment request does not create another entry.
6. Saving in a second stale tab requires reloading.
7. Existing patient payment screens remain separate.
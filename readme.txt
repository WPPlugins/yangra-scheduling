=== Yangra Scheduling ===
Contributors: metalfreek
Tags: booking, appointments, scheduling, calendar, reservations
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Appointment booking on your own WordPress site. Visitors pick a day and a time and book. No outside scheduling service, no monthly fee.

== Description ==

Yangra Scheduling puts a booking calendar on your own WordPress site. A visitor clicks a day, picks a time shown in
their own timezone, fills in a short form and books, all on the same page. You get an email, they get a
confirmation with a calendar file, and every booking stays in your own database.

No outside scheduling service is involved. Out of the box the booking calendar loads nothing from other servers:
its scripts, styles and data all come from your own site. The only exception is an optional CAPTCHA (Cloudflare
Turnstile or hCaptcha), which is off by default; if you turn one on, the CAPTCHA provider's script loads on pages
with the booking calendar (see "External services" below). The calendar takes on your theme's look, and never lets
a time slot take more bookings than it has seats, even when two people book at the same moment.

It suits consultations, lessons, appointments, rooms, classes and anything else booked in fixed time slots.

= Set up your availability =

* As many calendars as you need, for several people, rooms or services.
* Weekly opening hours, with as many time ranges per day as you need, so a lunch break doesn't close the day.
* Slot length, a buffer between appointments, and seats per slot for group sessions and classes.
* Each calendar has its own timezone, by default your site's.
* Date overrides: close a holiday, set different hours on one date, or open a day you're normally closed.
* Minimum notice (default 1 hour), a booking window (default 60 days ahead) and a maximum number of bookings per day.

= A booking calendar visitors find easy =

* A month grid with available days highlighted, then the open times for the chosen day.
* Times in the visitor's own timezone, labelled, with a switch to choose another timezone.
* Group slots show how many seats are left.
* While the visitor fills in the form, the calendar keeps checking their time is still free. If it's taken, they pick another time without retyping anything.
* Works with a keyboard and screen readers, and stacks neatly on phones.
* Booking form with name and email, plus phone and notes (each off, optional or required) and an optional privacy consent checkbox.
* Your own questions on each calendar's form: text, paragraph, dropdown, multiple choice, checkbox, number, email and date, each optional or required. Answers show with the booking and in your email.
* Calendars can be limited to logged-in members, with their name and email filled in.

= Emails that look after themselves =

* An email to the addresses you choose for every new booking and cancellation.
* A confirmation for the visitor with an `.ics` file for their calendar app and a private link to manage the booking.
* "Add to your calendar" right on the success screen: an `.ics` download, Google Calendar and Outlook.com.
* After booking, show your own message under the confirmation or send visitors on to a page of yours, such as an intake form or a thank-you page with conversion tracking.
* A reminder before the appointment, 24 hours ahead by default, or several per calendar, such as a day and an hour before.
* A daily agenda for each calendar listing the day's appointments, at the time you choose (07:00 by default).
* A report for each calendar on new bookings, cancellations and appointments, with the change since the period before, who cancelled and your busiest days and times, daily, weekly or monthly (weekly by default), and a site-wide roll-up across every calendar if you want one.
* The agenda and reports are skipped when there's nothing to tell you, and each can be switched off per calendar.
* A "Today's bookings" box on your WordPress dashboard with the rest of the day's appointments.
* Your own subject and text for any email, per calendar, starting from the built-in text, with placeholders such as the visitor's name and the date.
* Emails are sent in the background with retries, so a slow mail server never slows a booking down.

= Visitors can cancel or reschedule online =

The private link in each confirmation lets the visitor cancel without an account. You choose whether visitors can
cancel online and how many hours before the appointment they must do it, and whether they can move their booking to
another time before then.

= Manage bookings in WordPress =

* A bookings list you can filter by status and date and search by name or email.
* A day view of each day's appointments.
* Booking details, internal notes only staff see, cancelling, rescheduling and resending a confirmation.
* Require approval on a calendar: visitors' bookings wait for you to approve or reject them, holding their seat meanwhile, and the daily agenda lists them first.
* Add bookings yourself for phone or walk-in customers, with the option to skip the notice and window rules. Seats are never overbooked.
* A Reports screen for any day, week, month or date range, on one calendar or all of them: new bookings, cancellations, appointments held, the change since the period before, who cancelled and why, your busiest days and times, and what's coming up.

= Spam protection =

A hidden honeypot field, a minimum time to fill in the form, rate limits per IP address and per email, and a block
on the same person booking one slot twice are all on from the start, and none of them use third-party scripts. If
you want more, turn on Cloudflare Turnstile or hCaptcha with your own keys. These are external services: once
enabled, their script loads on pages with the booking calendar and each booking is checked with the provider. See
"External services" below for what is sent.

= Privacy built in =

* Bookings are included in WordPress's personal data export and anonymized by its erase tool.
* Suggested text for your privacy policy.
* Optionally anonymize or delete bookings a chosen number of days after the appointment.
* Your data is kept when you deactivate or delete the plugin, unless you choose to have it deleted.

= Add it anywhere =

Use the **Yangra Booking Calendar** block in the block editor, or the `[yangra_booking]` shortcode in the classic
editor and page builders. The script and styles load only on pages that show the calendar.

= Free and Pro =

The free plugin has every feature above, with no limit on calendars or bookings.

[Yangra Scheduling Pro](https://yangrasoft.com/yangra-scheduling) adds:

* Signed webhooks for Zapier, Make, n8n or your own systems, with retries and a delivery log.
* A private calendar feed to see bookings in Google Calendar, Outlook or Apple Calendar.
* A "My bookings" page where logged-in visitors see and manage all their bookings, and book the same calendar again in one click.
* Week and month views of bookings, with a color for each calendar.
* CSV export of bookings, and a CSV of each report's period, to download or attached to the report emails.
* Duplicate a calendar with all its settings and date overrides.
* A count of bookings awaiting approval on the admin menu.

== Installation ==

1. In WordPress, go to **Plugins → Add New Plugin**, search for "Yangra Scheduling", then click **Install Now** and **Activate**. Or upload the plugin folder to `/wp-content/plugins/` and activate it from the **Plugins** screen.
2. Go to **Yangra Scheduling → Calendars** and open the calendar created for you, open Monday to Friday, 9:00 to 17:00. Set its opening hours on the **Availability** tab, and the slot length and seats on the **General** tab.
3. Check who is emailed about bookings on the **Notifications** tab, and the sender name and address under **Yangra Scheduling → Settings**.
4. Add the **Yangra Booking Calendar** block to a page, or paste the shortcode shown on the **Calendars** screen.

== Frequently Asked Questions ==

= How do I add the booking calendar to a page? =

In the block editor, add the **Yangra Booking Calendar** block. Its settings choose the calendar, the first day of
the week and an accent color.

In the classic editor or a page builder, use the shortcode, which takes the same options:

`[yangra_booking calendar="3" first_day="sunday" accent="#0a7d4f"]`

* `calendar`: the calendar's ID, shown on **Yangra Scheduling → Calendars**. Without it, the first calendar.
* `first_day`: `0` to `6` (`0` is Sunday) or a weekday name. Without it, the site's setting under **Settings → General**.
* `accent`: a hex color. Text on it switches between white and near-black to stay readable.

The calendar's script and styles load only on pages that show it.

= How do I restyle the booking calendar? =

It uses your theme's font and text color. Set these CSS custom properties on `.yangra-booking`, or on any element
around it, such as `body`:

* `--yangra-booking-accent`: available days, time buttons and the main buttons. Default `#2563eb`.
* `--yangra-booking-accent-text`: text on the accent color. Default `#fff`.
* `--yangra-booking-muted`: secondary text and unavailable days. Default `#6b7280`.
* `--yangra-booking-border`: field and outline borders. Default `#d1d5db`.
* `--yangra-booking-error`: error messages. Default `#b91c1c`.
* `--yangra-booking-radius`: corner radius. Default `6px`.
* `--yangra-booking-gap`: spacing between parts. Default `1rem`.

For example: `body { --yangra-booking-accent: #7c3aed; --yangra-booking-radius: 0; }`

= Is the free version limited? =

It has no limit on calendars or bookings. Everything described above, apart from the Pro list, is in the free
plugin, with no locked settings or trial period.

= How are timezones handled? =

Each calendar has a timezone, where the appointments actually happen. Visitors see times in their own timezone,
detected by their browser and labelled, and can switch to another. Emails show the calendar's time, plus the
visitor's own when the clock differs.

= Can two people book the same slot? =

Only if it has more than one seat. A slot never takes more bookings than its seats, even if two visitors submit at
the same moment: the second one is told the time was just booked and can pick another without retyping anything.

= Can I run group sessions or classes? =

Yes. Set **Seats per slot** on the calendar's **General** tab. Visitors see how many seats are left.

= I need appointments of different lengths. =

Each calendar has one slot length. Create a calendar for each length.

= Does it take payments? =

No. Yangra Scheduling handles the booking only. With Pro, webhooks can pass each booking to your own payment or
invoicing tools.

= Does it sync with Google Calendar or Outlook? =

Each confirmation email includes an `.ics` file the visitor can add to any calendar app. With Pro, a private feed
URL shows all of a calendar's bookings in Google Calendar, Outlook or Apple Calendar. There's no two-way sync.

= Booking emails aren't arriving. =

The plugin sends email through WordPress, like most plugins do. Many hosts deliver WordPress email poorly, so we
recommend an SMTP plugin with a proper mail service. Failed sends are retried after 1, 5 and 15 minutes, and each
attempt is listed under **Tools → Scheduled Actions**, in the `yangra-scheduling` group.

= How do I stop spam bookings? =

The honeypot, minimum fill time, rate limits and duplicate check are on already. If bots still get through, turn
on Cloudflare Turnstile or hCaptcha under **Yangra Scheduling → Settings** with keys from your account with them.

= Can visitors change their own booking? =

They can cancel from the link in their confirmation email, if the calendar allows it and before the cutoff you set
on the **Rules** tab. With **Allow visitor reschedule** on, they can also move it to another time until the same
cutoff. You can always reschedule a booking yourself from the Bookings screen.

= What happens to visitors' data? =

Bookings are stored in your own database and never leave your site, except for the emails it sends and, if you
turn one on, the CAPTCHA check.

Bookings appear in WordPress's personal data tools, found by the visitor's email. **Tools → Export Personal Data**
includes them, and **Tools → Erase Personal Data** anonymizes them: the name, email, phone, notes and your
internal note are removed, and the appointment time stays. Suggested text for your privacy policy is under
**Settings → Privacy → Policy Guide**.

Under **Yangra Scheduling → Settings → Privacy and data** you can have bookings anonymized or deleted a chosen
number of days after the appointment. This is off by default.

= Is my data deleted when I delete the plugin? =

Not unless you ask. Tick **Delete all data on uninstall** under **Yangra Scheduling → Settings** first, and
deleting the plugin also deletes its calendars, bookings and settings. Otherwise they stay, ready for when you
install it again. Deactivating never deletes anything.

= Can I translate it? =

Yes. All text is translatable, through translate.wordpress.org or a plugin such as Loco Translate.

== External services ==

Yangra Scheduling works without any outside service. It contacts the services below only if you turn them on.

= Cloudflare Turnstile =

An optional CAPTCHA for the booking form, off by default. When you choose it under **Yangra Scheduling → Settings**
and enter your own keys, pages with the booking calendar load Turnstile's script from `challenges.cloudflare.com`,
which receives the visitor's IP address and browser details. Each time a visitor books, your site sends the
Turnstile token and the visitor's IP address to Cloudflare to check them.
[Terms of service](https://www.cloudflare.com/website-terms/) ·
[Privacy policy](https://www.cloudflare.com/turnstile-privacy-policy/)

= hCaptcha =

An optional CAPTCHA for the booking form, off by default. When you choose it under **Yangra Scheduling → Settings**
and enter your own keys, pages with the booking calendar load hCaptcha's script from `js.hcaptcha.com`, which
receives the visitor's IP address and browser details. Each time a visitor books, your site sends the hCaptcha
token and the visitor's IP address to `api.hcaptcha.com` to check them.
[Terms of service](https://www.hcaptcha.com/terms) · [Privacy policy](https://www.hcaptcha.com/privacy)

= Freemius =

The plugin uses the Freemius SDK for upgrades to Pro and licensing. It doesn't ask anything on activation and sends
nothing by default. If you choose to opt in, from the link under the plugin on the **Plugins** screen, it shares
basic, non-sensitive information about your site (such as its URL, WordPress and PHP versions, and the admin's name
and email) to receive security and feature updates. If you upgrade to Pro, license checks and updates go through
Freemius.
[Terms of service](https://freemius.com/terms/) · [Privacy policy](https://freemius.com/privacy/)

== Screenshots ==

1. The booking calendar on a page: available days highlighted and times in the visitor's timezone.
2. The booking form, shown inline with a summary of the chosen time.
3. The success screen, with buttons to add the booking to the visitor's calendar and the link to view or cancel it.
4. Weekly opening hours on the calendar's Availability tab, with several time ranges per day.
5. Date overrides: closing a date, or setting different hours on one day.
6. The bookings list, filtered by status and date.
7. The day view of bookings.
8. A booking's details, with its internal note.
9. The Reports screen.
10. The plugin settings: sender, reminder, owner emails, spam protection and privacy.

== Changelog ==

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.

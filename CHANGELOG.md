# What's new

## 5 December 2026

SMS sending
- Fixed: bulk messages to many people failed with "Max Number of Messages … is set to 20". Messages now go to Onfon in groups of 20, and if the account's limit is different, the system picks it up from Onfon's reply and adjusts by itself.
- New "Retry all failed" button on the message log sends every failed message again in one click (it follows the category or send you have filtered on).
- The status counts on the message log now cover all messages (not only the last 24 hours), so the Failed count and the Retry all failed button always show the same number.
- New switch on SMS providers: "Wait for delivery reports". If your provider cannot send delivery reports, switch it off: messages the provider accepts show as Sent instead of waiting forever, and the warning goes away.
- New "Not received" page under Messaging: pick a message you sent and see exactly who never got it, with the reason. People who got the same text from another send count as received. You can edit the message and send it again to just those people, or download the list.
- New "Delete all failed" button on the message log removes failed messages (all, or only the filtered send or category). You type the number shown to confirm. Who may do this is a new permission, "Delete failed messages from the log".
- The SMS balance on the dashboard now updates live: after every send and every 30 seconds while the dashboard is open, with the time it was last updated.

## 3 December 2026

Patient import
- Importing an Excel file no longer fails when dates of birth are real Excel dates; they are read correctly whether typed as text or picked as a date.

Faster SMS, live screens
- Messages now go out the moment you press Send. Before, they could wait up to a minute for the next background run.
- The message log, Inbox, dashboard, patient message history and the unread count in the menu now update by themselves within a few seconds: you see a message go from waiting to sent to delivered, and new replies appear, without refreshing.

Install it like an app
- You can now install the system on a phone, tablet or computer. It opens full screen with its own icon, like any other app. Use "Install app" at the bottom of the menu (on iPhone and iPad it shows how to add it from the Share button).
- When the internet drops, you see a clear "You are offline" page instead of a browser error, and the page opens again by itself when the connection is back. Clicking around while offline shows a short message and keeps you where you were.
- Pages open faster after the first visit because the app keeps its own files on the device. Patient details are never stored on the device.
- After an update you see "A new version is ready" with a Reload button, so nothing you are typing is lost.
- New app icon (a teal message bubble with a clock) in the browser tab and on the home screen.

Menu and look
- The full menu is back on the left, with every page listed by name under Workspace, Messaging and Administration. The page you are on is highlighted.
- The button next to the workspace name (or Ctrl+B) folds the menu down to icons to give pages more room; it stays that way next time.
- Install, What's new, the light/dark switch and Sign out are at the bottom of the menu. Your account (profile, theme, language, sign out) is the round picture at the top right.
- Cleaner, calmer screens: headings in normal letters instead of capitals, softer corners, and dashboard figures with a coloured icon, the number and how it changed against the previous period.

Email
- New Email page (Messaging → Email). Connect your own mail server (SMTP) or Postmark, Mailgun, Resend, SendGrid or Amazon SES, with a "Test connection" and a "Send test email" button.
- Add the domain you send from and the page lists the DNS records to add (SPF, DKIM, DMARC, bounce address), each with a copy button. It shows which ones are in place and checks again on its own every few hours.
- Add sender addresses, for example "Front desk" <bookings@yourclinic.co.ke>, and choose which kind of message each one sends (reminders, promotions…) and for which branch.
- Patients who said no to email for a kind of message are skipped, as with SMS.

New look
- Fresh design across the whole app: rounded cards, round buttons and bold headings, in teal and saffron by default.
- New dashboard: today's appointments on a timeline, messages per day for the week (delivered, failed, waiting), bookings for the next 7 days (confirmed or not) and a trend line on the main figures.

Changes
- Your workspace's colours, font and light or dark setting (Settings → Branding) now apply everywhere. Before, some of them were ignored.
- New "Heading font" setting for page titles.

## 2 December 2026

New
- Inbox. Replies from patients now show up in one place. You can answer them, hand a conversation to a colleague, or mark it done. The menu shows how many are unread.
- Patients can reply YES to confirm, NO to decline or R to ask for another time. The system updates the appointment and sends a short reply in their language.
- Groups. Make a list of patients by hand, or a group that fills itself (for example, everyone due for a check-up this month). You can send an SMS to a group or use it for recurring messages.
- Sign-in code by SMS. After the password, staff type a code sent to their phone, every time they sign in. Anyone without a phone number on their account is asked to add one first. Staff who use an authenticator app enter that code instead.
- Integrations page (Administration). Connect Slack, Microsoft Teams or Telegram to get staff alerts in your team chat, or any web API your other systems offer. Every connection has a test button, a log of what was sent (keys hidden) and an alert when it stops working.
- Google Calendar and Outlook. Appointments show up in your calendar as soon as they are booked. If someone moves or deletes the event in the calendar, the appointment is moved or cancelled too (you can choose to keep the clinic's time instead). By default the event shows only the appointment type, not the patient's name.
- This page, so you can see what changed.

Changes
- New sign-in screen with your clinic's name and logo.
- The menu is split into Workspace, Messaging and Administration.
- Changing the language now also changes statuses, stages and appointment words.
- The SMS providers page shows when the last delivery report and reply came in. Messages that used to say "Submitted" now say "Sent to network".

Fixes
- The Branches and Users pages no longer go blank.

## November 2026

First release for the clinic.
- Settings for the whole workspace and for each branch.
- Patients: list, search, profile, consent, import and export from Excel or CSV.
- Appointments: types, booking, calendar, today's list, statuses, visits and recall dates.
- Spectacle orders tracked by stage.
- SMS through Onfon, with balance, sender ID, test SMS and delivery reports.
- Message templates in English and Swahili.
- Send to one patient or many, message log, STOP and START, quiet hours.
- Appointment reminders and recurring messages.
- Dashboard.
- Sign-in with two-step verification, user roles, branches and invitations.
- Activity log of who changed what.

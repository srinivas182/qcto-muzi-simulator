# PUSH-1: "Are you still here?" reaches the learner with the page closed

Srini, 28 Dec 2026: "because u check-in page and u close it, how do learner get notification without app?" Approved:
"yes write and deploy it".

## Problem

The facilitator's "I'm still here" check (open 3 minutes) only shows while the learner has Julo open and on screen.
A learner who checked in and closed the page, or switched to another app or tab, never sees it and is counted as
missing. There is no app to install, and many learners use Android phones with little data.

## What market leaders do

| Product | How a mid-class attendance check reaches learners | Weakness for our learners |
| --- | --- | --- |
| Moodle Attendance | No mid-class check; self-marking only while the page is open | Leaving after check-in is not caught |
| Canvas / Instructure | Push only through its native app | Needs the app and an account on the phone |
| Google Classroom | App notifications; no attendance check | No attendance feature |
| Top Hat / iClicker | Attendance pop-ups in their app or open web page | App or open page needed; paid per student |
| Zoom / Teams | Attention tracking only for online classes | Not for a physical classroom |

## What we build

1. **Web push notifications** (no app). After checking in, on the check-in page or the signed-in learner screens,
   the learner sees "Get a notification when your facilitator checks attendance?" with **Turn on**. It is optional;
   the browser asks once. On iPhone it works when Julo is added to the Home Screen (iOS 16.4 or newer); the card
   says so.
2. When the facilitator taps **Are you still here?**, every learner checked in to that class with notifications on
   gets "Your facilitator asks: are you still here?" with sound and vibration as the phone allows. Tapping it opens
   the answer screen, which still checks the learner's location, as now.
3. **WhatsApp or SMS fallback** (per academy, off by default since each message costs money): after 1 minute, a
   learner who has not answered gets a short message on the learner's phone number with a link to the answer screen.
   WhatsApp needs an approved message template (`WHATSAPP_ATTENDANCE_TEMPLATE`); without it, SMS is used if set up.
4. **The facilitator sees how each learner was reached**: notification, WhatsApp, SMS, or on screen only.
5. **The learner controls it**: "Notifications on this phone" on/off on the check-in page and on Home; turning off
   deletes the subscription.
6. **Laptop**: the signed-in screens keep checking while the tab is in the background; the tab title flashes "Are
   you still here?" until answered.

## Security and POPIA

- Consent: notifications only after the learner turns them on; the subscription is deleted when turned off or when
  the browser reports it expired. Only the subscription (an address at the browser's push service and its keys) is
  stored, tied to the learner.
- The phone check-in page proves it is the registered phone (its key signs the request), as for check-in.
- The server sends only to the browsers' own push services (Google, Mozilla, Apple, Microsoft): any other address is
  refused (no server-side request forgery).
- The notification text holds no personal details: no name, no class name.
- The VAPID key pair is made on the server on the next update and never printed or put in git.

## Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
| --- | --- | --- |
| Checks only reach open pages | Web push with the page closed, no app | This sprint |
| Notifications need the vendor's app | Plain browser; Android first, iPhone via Home Screen | This sprint |
| No second route when push fails | WhatsApp or SMS after 1 minute (academy's choice) | This sprint |
| Facilitators can't tell who was reached | "Reached by" on the register | This sprint |
| Laptop tabs in the background miss it | Keeps checking; flashing tab title | This sprint |
| Notifications only for attendance | Class starting in 10 minutes; evidence signed off | Proposed for later |
| The Expo app has no check | Native notifications in the Expo app | Proposed for later |

## Report (28 Dec 2026)

- Web push with `minishlink/web-push` (VAPID, encrypted payloads); `push_subscriptions` table (RLS); key pair made
  by `./deploy.sh update` once and written into `.env.production` (never shown). Without keys the cards stay hidden.
- Turning on: the check-in page (signed by the registered phone, action `push`) and the signed-in learner screens
  (`POST /learn/push`). Turning off deletes the subscription. Addresses must be on Google, Mozilla, Apple or Microsoft
  push services. Expired subscriptions are deleted when the browser says so.
- On "Are you still here?": a queued job notifies everyone checked in who has not answered (no name or class in the
  text); a second job one minute later sends WhatsApp or SMS (the existing reminder route and usage caps) to those
  still not answered, only if the academy turned it on (register page, academy admins only; audited).
- Register: "Notifications on: n of N", and "Reached by notification / WhatsApp / SMS" per learner.
- Service worker `/sw.js` (shows the notification, opens the answer page on tap, caches nothing), web app manifest
  and Home Screen icon (iPhone needs Julo on the Home Screen). Laptop tabs keep checking in the background and the
  tab title flashes while a check waits.
- Tests: API (notify, fallback only for non-answerers, forged phone request refused, foreign push address refused,
  expired subscription deleted, register reach, admin-only toggle), key pair and encryption with the library, allowed
  hosts; web (turn on/off, blocked, iPhone hint). First load 169.9 KB.

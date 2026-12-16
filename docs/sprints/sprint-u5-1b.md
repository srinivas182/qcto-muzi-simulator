# Sprint U5-1b: Learner top bar, facilitator messages, Challenges and Me (previews L1 and L2)

## Spec and report

**What leaders do.** Duolingo shows the streak in the top bar. Coursera and Udemy use a bell for instructor announcements. Duolingo's "leagues" and Khan Academy's mastery ladder show progress as levels.

**Their weaknesses for our learners:**
- Instructor messages reach learners by email or as course announcements, not tied to the learner's next step.
- Levels are badges, not real work passed with a mark and a date.

**Built:**
- **Top bar (L1):** "My courses" and "My skills" on the wide bar (the phone bar keeps Home, Courses, Challenges, Me). A 🔥 streak chip and a bell with a count of unread messages from the facilitator. Opening the bell marks them as read.
- **Facilitator messages (new):**
  - Table `learner_messages`, with row-level security per academy.
  - `POST /enrolments/{e}/messages` for facilitators and admins; every send is audited.
  - `GET /learn/messages` and `POST /learn/messages/read` for the learner.
  - Only what the facilitator wrote is stored, and it is never sent to AI.
- **Coming up (L1):** now also shows the latest facilitator message.
- **Challenges (L2):** the real jobs passed, highest level first, each with its mark and the date it was passed. When a challenge is open, the next one is shown locked with "Unlocks in n days".
- **Me (L2):** one list with:
  - My skills, by outcome, with "Practise my weakest skill"
  - My marks
  - Assessments
  - My skills passport
  - Reminders
  - Language (four buttons)
  - Data saver
  - My details
- **Phone home (L2):** order is Continue, challenge, Coming up, then today's goal.

**Screens:**
- `assets/U5-1b-L2-preview-vs-built.png`: preview on top, built below (phone width).
- `assets/U5-1b-L1-topbar-built.png`: the wide screen with the streak chip and the bell.

## Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
|---|---|---|
| Instructor messages are separate from the next step | Facilitator message in Coming up and under the bell | In this sprint |
| Levels are only badges | Real jobs passed by level, with mark and date | In this sprint |
| Settings are buried | Me puts language, data saver and reminders one tap away | In this sprint |
| Facilitator "Message" button on provider screens | Send button on "Needs you today" rows | U5-2 |
| Same layout in the Expo app | Phone app Home, Challenges and Me to match L2 | U5-1c (after HQ and provider screens) |
| Offline topic card ("Topic 5 saved for offline") | Show the offline download in the phone app | Proposed with U5-1c |

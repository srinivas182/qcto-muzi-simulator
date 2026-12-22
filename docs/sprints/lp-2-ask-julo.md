# LP-2: "Ask Julo", the platform website's assistant

Agreed with Srini (21 Dec 2026): a visitor can ask a question on julocodesimulators.com and get an answer taken only
from the website's own words, with links to the pages it came from. HQ sees what people ask, so the website can answer
it next time.

## What market leaders do

| Leader | What they do | Weakness for us |
|---|---|---|
| Intercom Fin, Drift, HubSpot chat | AI answers from a help centre, hand-over to sales | Script-heavy widgets that slow the page; answers can drift beyond the source; cookies and tracking |
| Docebo, TalentLMS sites | Chat that books a demo | Mostly a lead form in disguise |

## What we build

- `/ask` on the bare domain, and an "Ask Julo" button on every page. A plain form (no JavaScript, no cookies): the
  question goes to the server, which finds the most relevant passages of the website (pages, questions and answers,
  guides) and asks the AI to answer **only from those passages**. If they don't answer it, Julo says so and offers
  the demo form. The answer links to the pages it used.
- Uses HQ's own AI key (HQ → Integrations) and respects HQ's monthly AI budget. Without a key, or over budget, the page
  says Julo is not available and points to the demo form.
- **POPIA:** the form asks visitors not to include personal details. A question with an ID number, email address or
  phone number is not sent to the AI or kept; the visitor is asked to use the demo form instead. Only the question,
  the answer and the time are kept (no IP address, no name).
- Limits: a few questions a minute per visitor, and a daily cap for the whole site.
- **HQ → Website questions:** what visitors asked, the answer they got, and whether Julo could answer, newest first.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Chat widgets add heavy scripts and tracking | A plain form, no JavaScript, no cookies | This sprint |
| AI answers drift beyond what the company says | Answers only from the website's own passages, with links | This sprint |
| Visitors paste personal details into chats | Questions with personal details are not sent or kept | This sprint |
| Nobody learns from unanswered questions | HQ list of questions, unanswered ones marked | This sprint |
| Answers in isiZulu, isiXhosa and Afrikaans | The website is English today; answer in the visitor's language later | Proposed later |

## LP-2 report (22 Dec 2026)

- `/ask` and an "Ask Julo" button on every platform page (not printed). Plain forms: no JavaScript, no cookies.
- The server splits the website into passages (each section of the five pages, the programme list, each guide
  section), leaving out the sample product screens, charts and photo captions, so sample figures are never repeated
  as facts. The best-matching passages and the question are all the AI sees; it must answer from them only, in at
  most 90 words, and say which passages it used. Those pages are linked under the answer.
- Nothing matches: Julo says it can't find it on the website (no AI call) and the question is marked for HQ.
- Personal details (13-digit ID numbers, email addresses, SA phone numbers) are refused before anything is sent or
  kept. A forged or missing form token, or the hidden field filled, is refused too.
- Limits: 6 questions a minute per visitor (its own counter), 300 a day for the whole site, HQ's monthly AI budget.
- Kept: the question, the answer and whether it was answered, with the time. No IP address, no name.
- **HQ → Website questions** (`providers.view`): the last 200, a filter for unanswered ones, counts for 30 days, and a
  notice when Julo is off (no key, or budget used).
- Tests: AskJuloTest (answers with links; only website passages sent, no sample figures; personal details, bots and
  the daily cap stopped with nothing sent or kept; no key; HQ list) and websiteQuestions.test.tsx.

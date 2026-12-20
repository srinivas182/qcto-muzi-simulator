<?php

declare(strict_types=1);

/*
 * J3a: short "how do I…" notes for the Ask assistant, keyed by the menu item (config/navigation.php) they belong to.
 * A person only gets the notes for menu items their role shows, so the assistant never explains screens they
 * cannot open. Keep each note short, factual and in the words the screens use.
 */
return [
    // Provider: overview and people
    'admin' => 'The Dashboard shows today at a glance: active learners, classes running, learners who have gone quiet and what needs attention.',
    'admin.reports' => 'Reports show progress, simulator results and completion per programme and class. Download a CSV with the export button (needs the export permission).',
    'admin.learners' => 'Learners lists everyone registered. Open a learner to see their classes, progress and QCTO details. Add a learner with "Add learner"; ID numbers are stored encrypted and shown only with the reveal permission.',
    'admin.applications' => 'Applications are sign-ups from your website. Open one to accept it (it becomes a learner you can enrol) or decline it.',
    'admin.cohorts' => 'Cohorts are your classes. Create one with "New cohort" (centre, programme, dates, facilitators). Open a cohort to add learners, share the join code or QR poster, move or withdraw learners, see where learners are on the learning path, and open Class mode or the progress grid.',
    'admin.team' => 'Staff lists your team. Invite someone by email with a role, in every centre or only the centres you choose; they set their own password.',
    'admin.roles' => 'Roles decide what each person can see and do. Edit a role\'s permissions, or preview what a role sees before you save.',
    'admin.centres' => 'Centres are your training venues. Classes are run at a centre, and attendance is taken per centre.',
    // Provider: curriculum
    'admin.programmes' => 'Programmes are the QCTO programmes your academy is licensed for, with their modules, outcomes, lessons and simulators.',
    'admin.simulators' => 'The Simulator gallery lets you try every simulator in your programmes, as a learner would.',
    'admin.guide' => 'The Mentor guide explains to workplace mentors what to check and sign during workplace days.',
    // Provider: teaching and quality
    'teach' => 'My classes lists the classes you facilitate. Open one to see learners, who is stuck and who has gone quiet.',
    'teach.live' => 'Live classroom runs a simulator for the whole class from your screen, with learners answering on their phones.',
    'teach.attendance' => 'Attendance: pick the class and date, mark each learner present, late or absent, and save. Learners can also check in with the class QR code.',
    'assess' => 'To review lists learners\' evidence waiting for an assessor. Open an item, check it against the criteria and record competent or not yet competent with feedback.',
    'moderate' => 'Moderation samples assessors\' decisions. Open a sample, check the decision and evidence, and confirm or refer it back.',
    'qa.verification' => 'Verification documents keeps what a SETA verifier asks about the academy and its people: the accreditation letter, and each assessor\'s and moderator\'s registration, letter and signed SLA, with expiry warnings 60 days ahead.',
    'qa.eisa' => 'EISA readiness shows which learners meet the requirements to sit the external assessment, and what is missing for the rest.',
    'mentor' => 'Workplace days: confirm the days a learner worked with you and what they did.',
    // Provider: account
    'admin.academy' => 'Academy details hold your registration details, contact details and settings such as camera checks for tests, AI customer roleplay and the Ask assistant.',
    'admin.presenters' => 'Trainer presenters let your own trainers appear as video presenters, only with their signed consent.',
    'admin.licences' => 'Plan & seats shows each centre, its programmes and seats (used and free) and when everything renews. Add a centre, a programme or seats, or move unused seats between centres, from here.',
    'admin.billing' => 'Billing shows invoices and payments. Download an invoice as PDF.',
    'admin.branding' => 'Branding sets your logo, colours and display name for learner screens. The platform footer always stays.',
    'admin.website' => 'Website builds your public academy website with programmes and an application form.',
    'admin.audit' => 'The Audit log records sensitive actions: who did what and when.',
    // Learners
    'learn' => 'Home shows your programmes. Tap a programme to see your learning path: units in the order Watch, Practise, Check, with recap checkpoints. "Up next" always shows the best next step.',
    'learn.simulate' => 'Simulate lists all your simulators. Guided mode shows hints, Practice lets you try freely, and Real job is scored like the workplace.',
    'learn.courses' => 'Courses lists your video lessons. Finish a lesson\'s quick checks to complete it; it then adds flashcards to your Daily review.',
    'learn.progress' => 'Progress shows your credits, units done, stars and badges, and what to practise next.',
    // HQ
    'hq' => 'The HQ Dashboard shows providers, active learners, content status and alerts across the platform.',
    'hq.reports' => 'HQ reports show counts across providers and content analytics, never learner names.',
    'hq.programmes' => 'Programmes lists every QCTO programme with its versions. Publish a new version to change the curriculum; old classes stay on their version.',
    'hq.build' => 'Build a programme: 1) import the curriculum document, 2) generate drafts of video lessons, simulators and assessments for each outcome (videos can wait until the script is reviewed), 3) have a subject expert review each draft, then publish everything reviewed.',
    'hq.trial' => 'Presenter trial makes a short sample video with a chosen presenter and voice, with a link to share for feedback.',
    'hq.presenters' => 'Trainer presenters lists providers\' trainer presenters and their consent status.',
    'hq.simulators' => 'The Simulator gallery shows every simulator to try.',
    'hq.studio.scenarios' => 'Scenario Studio edits simulator scenarios: steps, choices, scoring and 3D scenes.',
    'hq.studio.courses' => 'Course Studio edits lessons: text, key points, narration, quick checks, translations and presenter videos.',
    'hq.review' => 'The Review queue lists drafts waiting for a subject expert. Only reviewed content can be published to learners.',
    'hq.providers' => 'Training providers lists every provider. Open one for its details, seats, usage and a time-limited support session.',
    'hq.packages' => 'Packages define what providers buy: programmes and seat prices.',
    'hq.billing' => 'Billing shows invoices and payments across providers.',
    'hq.support' => 'Support lists providers\' support tickets.',
    'hq.roles' => 'Roles & staff manage HQ staff and what each role can do.',
    'hq.settings' => 'Integrations hold the platform keys and options: AI, email, messages, voices and presenters. Keys are write-only; only the last 4 characters show.',
    'hq.audit' => 'The Audit log records sensitive actions across the platform.',
];

<?php

declare(strict_types=1);

/*
| Menu items and the permission each needs. Drives the role-aware home (Sprint 1.5) and
| "preview as this role". A person sees an item only if they hold its permission.
| `id` is stable: the apps translate the label with the key nav.<id>.
*/
return [

    'tenant' => [
        ['id' => 'admin', 'section' => 'Overview', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'path' => '/admin', 'permission' => 'tenant.dashboard.view'],
        ['id' => 'admin.reports', 'section' => 'Overview', 'label' => 'Reports', 'icon' => 'chart-pie', 'path' => '/admin/reports', 'permission' => 'reports.view'],
        ['id' => 'company', 'section' => 'Overview', 'label' => 'Our learners', 'icon' => 'briefcase', 'path' => '/company', 'permission' => 'company.portal'], // U7-2b
        ['id' => 'admin.projects', 'section' => 'Overview', 'label' => 'SETA projects', 'icon' => 'briefcase', 'path' => '/admin/projects', 'permission' => 'projects.view'], // U7-2
        ['id' => 'admin.programmes', 'section' => 'Curriculum', 'label' => 'Programmes', 'icon' => 'graduation-cap', 'path' => '/admin/programmes', 'permission' => 'catalogue.view'],
        ['id' => 'admin.simulators', 'section' => 'Curriculum', 'label' => 'Simulator gallery', 'icon' => 'box', 'path' => '/admin/simulators', 'permission' => 'catalogue.view'],
        ['id' => 'admin.guide', 'section' => 'Curriculum', 'label' => 'Mentor guide', 'icon' => 'book-open', 'path' => '/admin/guide', 'permission' => 'catalogue.view'],
        ['id' => 'admin.learners', 'section' => 'People', 'label' => 'Learners', 'icon' => 'users', 'path' => '/admin/learners', 'permission' => 'learners.view'],
        ['id' => 'admin.applications', 'section' => 'People', 'label' => 'Applications', 'icon' => 'user-plus', 'path' => '/admin/applications', 'permission' => 'learners.manage'],
        ['id' => 'admin.phonecheck', 'section' => 'People', 'label' => 'Phone numbers to fix', 'icon' => 'id-card', 'path' => '/admin/phonecheck', 'permission' => 'learners.manage'], // OPS-2
        ['id' => 'admin.cohorts', 'section' => 'People', 'label' => 'Classes', 'icon' => 'graduation-cap', 'path' => '/admin/cohorts', 'permission' => 'classes.view'],
        ['id' => 'admin.team', 'section' => 'People', 'label' => 'Staff', 'icon' => 'user-plus', 'path' => '/admin/team', 'permission' => 'staff.manage'], // CS-1
        ['id' => 'admin.roles', 'section' => 'People', 'label' => 'Roles', 'icon' => 'shield-check', 'path' => '/admin/roles', 'permission' => 'roles.manage_tenant'],
        ['id' => 'admin.centres', 'section' => 'People', 'label' => 'Centres', 'icon' => 'building', 'path' => '/admin/centres', 'permission' => 'centres.manage'],
        ['id' => 'admin.centresite', 'section' => 'People', 'label' => 'Centre web pages', 'icon' => 'globe', 'path' => '/admin/centresite', 'permission' => 'centres.page'], // WT-4
        ['id' => 'teach', 'section' => 'Teaching', 'label' => 'My classes', 'icon' => 'users-round', 'path' => '/teach', 'permission' => 'classes.view'],
        ['id' => 'teach.attendance', 'section' => 'Teaching', 'label' => 'Attendance', 'icon' => 'calendar-check', 'path' => '/teach/attendance', 'permission' => 'attendance.mark'],
        ['id' => 'assess', 'section' => 'Quality assurance', 'label' => 'To review', 'icon' => 'inbox', 'path' => '/assess', 'permission' => 'assessments.review'],
        ['id' => 'moderate', 'section' => 'Quality assurance', 'label' => 'Moderation', 'icon' => 'gavel', 'path' => '/moderate', 'permission' => 'moderation.perform'],
        ['id' => 'qa.eisa', 'section' => 'Quality assurance', 'label' => 'EISA readiness', 'icon' => 'clipboard-check', 'path' => '/qa/eisa', 'permission' => 'eisa.manage'],
        ['id' => 'qa.verification', 'section' => 'Quality assurance', 'label' => 'Verification documents', 'icon' => 'folder-check', 'path' => '/qa/verification', 'permission' => 'academy.manage'], // SF-4a-1
        ['id' => 'mentor', 'section' => 'Quality assurance', 'label' => 'Workplace days', 'icon' => 'briefcase', 'path' => '/mentor', 'permission' => 'attendance.confirm_workplace'],
        ['id' => 'admin.academy', 'section' => 'Account', 'label' => 'Academy details', 'icon' => 'building-2', 'path' => '/admin/academy', 'permission' => 'academy.manage'],
        ['id' => 'admin.presenters', 'section' => 'Account', 'label' => 'Trainer presenters', 'icon' => 'presentation', 'path' => '/admin/presenters', 'permission' => 'academy.manage'], // A4
        ['id' => 'admin.licences', 'section' => 'Account', 'label' => 'Plan & seats', 'icon' => 'key-round', 'path' => '/admin/licences', 'permission' => 'licences.manage'],
        ['id' => 'admin.billing', 'section' => 'Account', 'label' => 'Billing', 'icon' => 'receipt', 'path' => '/admin/billing', 'permission' => 'billing.tenant'],
        ['id' => 'admin.branding', 'section' => 'Account', 'label' => 'Branding', 'icon' => 'palette', 'path' => '/admin/branding', 'permission' => 'branding.manage'],
        ['id' => 'admin.website', 'section' => 'Account', 'label' => 'Website', 'icon' => 'globe', 'path' => '/admin/website', 'permission' => 'branding.manage'],
        ['id' => 'admin.documents', 'section' => 'Account', 'label' => 'Document templates', 'icon' => 'folder-check', 'path' => '/admin/documents', 'permission' => 'documents.manage'], // U7-1
        ['id' => 'admin.audit', 'section' => 'Account', 'label' => 'Audit log', 'icon' => 'scroll-text', 'path' => '/admin/audit', 'permission' => 'audit.view_tenant'],
        ['id' => 'learn', 'section' => 'Learn', 'label' => 'Home', 'icon' => 'house', 'path' => '/learn', 'permission' => 'learning.use'],
        ['id' => 'learn.courses', 'section' => 'Learn', 'label' => 'Courses', 'icon' => 'play-circle', 'path' => '/learn/courses', 'permission' => 'learning.use'],
        // OB-15 (25 Dec 2026): attendance in the menu, not only inside a course. Not on the phone's bottom bar.
        ['id' => 'learn.attendance', 'section' => 'Learn', 'label' => 'Attendance', 'icon' => 'calendar-check', 'path' => '/learn/attendance', 'permission' => 'learning.use'],
        // U1-3: the phone's bottom bar reads Home · Courses · Challenges · Me.
        ['id' => 'learn.simulate', 'section' => 'Learn', 'label' => 'Challenges', 'icon' => 'trophy', 'path' => '/learn/simulate', 'permission' => 'learning.use'],
        ['id' => 'learn.progress', 'section' => 'Learn', 'label' => 'Me', 'icon' => 'circle-user', 'path' => '/learn/progress', 'permission' => 'learning.use'],
        // 5c-2 (Srini, 20 Dec 2026): learners get the side menu too; their file sits in its own group.
        ['id' => 'learn.documents', 'section' => 'My file', 'label' => 'My documents', 'icon' => 'file-text', 'path' => '/learn/documents', 'permission' => 'learning.use'],
        ['id' => 'learn.details', 'section' => 'My file', 'label' => 'My details', 'icon' => 'id-card', 'path' => '/learn/details', 'permission' => 'learning.use'],
        ['id' => 'learn.account', 'section' => 'My file', 'label' => 'Sign-in and security', 'icon' => 'key-round', 'path' => '/learn/account', 'permission' => 'learning.use'],
        ['id' => 'review', 'section' => 'Review', 'label' => 'Review packs', 'icon' => 'folder-check', 'path' => '/review', 'permission' => 'review_pack.view'],
    ],

    'platform' => [
        ['id' => 'hq', 'section' => 'Overview', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'path' => '/hq', 'permission' => 'platform.dashboard.view'],
        ['id' => 'hq.reports', 'section' => 'Overview', 'label' => 'Reports', 'icon' => 'chart-pie', 'path' => '/hq/reports', 'permission' => 'providers.view'],
        ['id' => 'hq.programmes', 'section' => 'Content', 'label' => 'Programmes', 'icon' => 'graduation-cap', 'path' => '/hq/programmes', 'permission' => 'programmes.view'],
        ['id' => 'hq.build', 'section' => 'Content', 'label' => 'Build a programme', 'icon' => 'wand-sparkles', 'path' => '/hq/build', 'permission' => 'content.author'], // B1
        ['id' => 'hq.templates', 'section' => 'Content', 'label' => 'Document templates', 'icon' => 'folder-check', 'path' => '/hq/templates', 'permission' => 'templates.manage'], // U7-1
        ['id' => 'hq.feedback', 'section' => 'Content', 'label' => 'Tester feedback', 'icon' => 'inbox', 'path' => '/hq/feedback', 'permission' => 'content.review'],
        ['id' => 'hq.simulators.health', 'section' => 'Content', 'label' => 'Simulator health', 'icon' => 'list-checks', 'path' => '/hq/simulators/health', 'permission' => 'content.review'], // SC-1
        // 16 Dec 2026 ("HQ too hard"): the everyday menu is Programmes, Readiness, Build, Tester feedback; the specialist
        // studios sit under Tools, folded until opened (each is also one click from a programme's topic editor).
        ['id' => 'hq.trial', 'section' => 'Tools', 'label' => 'Presenter trial', 'icon' => 'clapperboard', 'path' => '/hq/trial', 'permission' => 'settings.manage'], // A3
        ['id' => 'hq.presenters', 'section' => 'Tools', 'label' => 'Trainer presenters', 'icon' => 'presentation', 'path' => '/hq/presenters', 'permission' => 'settings.manage'], // A4
        ['id' => 'hq.simulators', 'section' => 'Tools', 'label' => 'Simulator gallery', 'icon' => 'box', 'path' => '/hq/simulators', 'permission' => 'programmes.view'],
        ['id' => 'hq.studio.scenarios', 'section' => 'Tools', 'label' => 'Scenario Studio', 'icon' => 'box', 'path' => '/hq/studio/scenarios', 'permission' => 'content.author'],
        ['id' => 'hq.studio.courses', 'section' => 'Tools', 'label' => 'Course Studio', 'icon' => 'clapperboard', 'path' => '/hq/studio/courses', 'permission' => 'content.author'],
        ['id' => 'hq.review', 'section' => 'Tools', 'label' => 'Review queue', 'icon' => 'list-checks', 'path' => '/hq/review', 'permission' => 'content.review'],
        ['id' => 'hq.providers', 'section' => 'Business', 'label' => 'Training providers', 'icon' => 'building-2', 'path' => '/hq/providers', 'permission' => 'providers.view'],
        ['id' => 'hq.websites', 'section' => 'Business', 'label' => 'Academy websites', 'icon' => 'globe', 'path' => '/hq/websites', 'permission' => 'providers.view'], // WT-4
        ['id' => 'hq.websitequestions', 'section' => 'Business', 'label' => 'Website questions', 'icon' => 'inbox', 'path' => '/hq/websitequestions', 'permission' => 'providers.view'], // LP-2
        ['id' => 'hq.phonecheck', 'section' => 'Business', 'label' => 'Phone number check', 'icon' => 'id-card', 'path' => '/hq/phonecheck', 'permission' => 'providers.view'], // OPS-2: counts only
        ['id' => 'hq.signups', 'section' => 'Business', 'label' => 'Sign-ups', 'icon' => 'user-plus', 'path' => '/hq/signups', 'permission' => 'providers.manage'], // CP-3
        ['id' => 'hq.prices', 'section' => 'Business', 'label' => 'Price list', 'icon' => 'receipt', 'path' => '/hq/prices', 'permission' => 'packages.manage'], // CP-2
        // 19 Dec 2026: Packages left the menu: prices are set on the Price list (each seat price is kept as a package; history at /hq/packages).
        ['id' => 'hq.billing', 'section' => 'Business', 'label' => 'Billing', 'icon' => 'receipt', 'path' => '/hq/billing', 'permission' => 'billing.view'],
        ['id' => 'hq.support', 'section' => 'Business', 'label' => 'Support', 'icon' => 'life-buoy', 'path' => '/hq/support', 'permission' => 'support.tickets'],
        ['id' => 'hq.roles', 'section' => 'System', 'label' => 'Roles & staff', 'icon' => 'shield-check', 'path' => '/hq/roles', 'permission' => 'roles.manage_platform'],
        ['id' => 'hq.settings', 'section' => 'System', 'label' => 'Integrations', 'icon' => 'plug', 'path' => '/hq/settings', 'permission' => 'settings.manage'],
        ['id' => 'hq.audit', 'section' => 'System', 'label' => 'Audit log', 'icon' => 'scroll-text', 'path' => '/hq/audit', 'permission' => 'audit.view_all'],
        ['id' => 'hq.security', 'section' => 'System', 'label' => 'Security', 'icon' => 'shield-alert', 'path' => '/hq/security', 'permission' => 'roles.manage_platform'], // SEC-4
    ],
];

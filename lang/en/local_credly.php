<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * English language strings for local_credly.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['activitymissing'] = 'Activity no longer exists';
$string['addmapping'] = 'Add badge mapping';
$string['apierror'] = 'Credly API error ({$a->code}, {$a->reason}): {$a->message}';
$string['apitoken'] = 'Authorization token';
$string['apitoken_desc'] = 'The Credly organisation authorization token (Organisation settings > Developers > API Tokens in Credly). It is stored in the site configuration and is only visible to site administrators. Credly tokens expire after 180 days by default, so remember to replace it before then.';
$string['assessment'] = 'Assessment';
$string['assessment_help'] = 'The graded activity that awards the badge, for example a quiz, an assignment or an LMS Labs AI Knowledge Check. Any activity that sends grades to the gradebook can be used. The badge is issued when the student\'s gradebook grade for this activity meets the pass criteria, including grades entered or changed manually by a teacher.';
$string['attempts'] = '{$a} attempts';
$string['autoissue'] = 'Issue automatically';
$string['autoissue_desc'] = 'Issue the badge as soon as a student passes';
$string['available'] = 'Available';
$string['badgeid'] = 'Credly badge ID';
$string['badgename'] = 'Credly badge';
$string['badgetemplate'] = 'Credly badge template';
$string['badgetemplate_help'] = 'The Credly badge template to issue. The list comes from the badge templates synchronised from Credly by the site administrator. Only active templates are shown.';
$string['confirmdeletemapping'] = 'Delete this badge mapping? Badges already issued are not affected, but no new badges will be issued for this assessment.';
$string['connectionauth'] = 'Credly rejected the credentials. Check the organisation ID and authorization token. Credly said: {$a}';
$string['connectionfailed'] = 'Could not connect to Credly: {$a}';
$string['connectionok'] = 'Connection to Credly succeeded. The organisation has {$a} badge template(s).';
$string['coursebadges'] = 'Credly badges';
$string['coursebadges_desc'] = 'Choose which assessments in this course award a Credly digital badge, and the grade needed to earn it. A student receives each badge only once, however many attempts they make.';
$string['coursedeleted'] = 'Course deleted';
$string['credly:managecourse'] = 'Configure Credly badge mappings in a course';
$string['credly:retry'] = 'Retry failed Credly badge requests';
$string['credly:viewreport'] = 'View the Credly badge issuance report';
$string['credlystate'] = 'Credly status';
$string['credlystate:accepted'] = 'Accepted';
$string['credlystate:pending'] = 'Waiting for the earner to accept';
$string['credlystate:rejected'] = 'Rejected by the earner';
$string['credlystate:revoked'] = 'Revoked';
$string['credlystate:unknown'] = 'Not checked yet';
$string['currentenvironment'] = 'Environment: {$a}';
$string['dateissued'] = 'Date issued';
$string['defaultpasspercent'] = 'Default passing percentage';
$string['defaultpasspercent_desc'] = 'Suggested passing percentage when a teacher adds a new badge mapping with a custom passing percentage.';
$string['demobadgeearnedby'] = 'Earned by {$a}';
$string['demobadgenotfound'] = 'This demo badge does not exist or has been reset.';
$string['demobadges'] = 'Demo badges';
$string['demobadgesissued'] = 'Demo badges issued: {$a}';
$string['demonotactive'] = 'Demo mode is not switched on. These are badges from an earlier demo.';
$string['demonotice'] = 'Demo mode: Credly is simulated inside Moodle. Nothing is sent to Credly, no email is sent and these badges are not real.';
$string['demooutagehelp'] = 'To see automatic retries, give a test student the email {$a->email}. Their next badge meets a simulated Credly outage {$a->count} more time(s) before it is issued.';
$string['demoreset'] = 'Reset demo badges';
$string['demoresetdone'] = 'Demo badges have been reset.';
$string['demotemplate'] = 'Badge template';
$string['demoview'] = 'View';
$string['editmapping'] = 'Edit badge mapping';
$string['enabled'] = 'Enable Credly integration';
$string['enabled_desc'] = 'When disabled, no badges are queued or sent to Credly. Existing mappings and records are kept.';
$string['environment'] = 'Credly environment';
$string['environment:demo'] = 'Demo (no Credly connection, for trying the plugin)';
$string['environment:production'] = 'Production (api.credly.com)';
$string['environment:sandbox'] = 'Sandbox (sandbox-api.credly.com)';
$string['environment_desc'] = 'Use the sandbox with a Credly sandbox organisation for testing. Badges issued in the sandbox are not real. Demo simulates Credly inside Moodle so you can try the plugin without a Credly account: the organisation ID and token are ignored, nothing is sent to Credly and no real badges are issued. After switching from Demo to Sandbox or Production, synchronise templates again and update any course mappings that use demo templates.';
$string['error:disabled'] = 'The Credly integration was disabled when the request was processed.';
$string['error:duplicatemapping'] = 'This assessment is already mapped to this badge template.';
$string['error:invalidemail'] = 'The student\'s email address "{$a}" is not valid. Correct it in the user profile, then retry.';
$string['error:mappingdeleted'] = 'The badge mapping was deleted before the badge was sent.';
$string['error:nogradepass'] = 'This activity has no grade to pass set. Set a grade to pass in the activity settings, or use a custom passing percentage.';
$string['error:notconfigured'] = 'The Credly organisation ID and authorization token have not been set.';
$string['error:notpassed'] = 'The student\'s grade no longer meets the pass criteria.';
$string['error:passpercent'] = 'Enter a percentage greater than 0 and no more than 100.';
$string['error:templateunavailable'] = 'The Credly badge template is no longer available (archived or deleted in Credly).';
$string['error:userdeleted'] = 'The user account has been deleted.';
$string['error:usersuspended'] = 'The user account is suspended.';
$string['errordetails'] = 'Error details';
$string['failedcount'] = '{$a} failed';
$string['filteredcourse'] = 'Course: {$a}';
$string['filterstatus'] = 'Status';
$string['grade'] = 'Assessment grade';
$string['gradepasslabel'] = 'grade to pass {$a}';
$string['integrationdisabled'] = 'The Credly integration is disabled or not configured. No badges will be issued until a site administrator enables it.';
$string['issuedcount'] = 'Badges issued';
$string['lastsync'] = 'Last synchronised: {$a}';
$string['mappingdeleted'] = 'Badge mapping deleted.';
$string['mappingsaved'] = 'Badge mapping saved.';
$string['mappingscount'] = 'Mappings';
$string['maxretries'] = 'Automatic retries';
$string['maxretries_desc'] = 'How many times a request that failed because Credly was unavailable, timed out or rate limited is retried automatically (waiting 5 minutes, then 10, 20 and so on) before it is marked as failed.';
$string['messageprovider:badgeissued'] = 'Credly digital badge issued';
$string['nomappings'] = 'No assessments are mapped to Credly badges in this course yet.';
$string['notemplates'] = 'No Credly badge templates have been synchronised yet. A site administrator can synchronise them from Site administration > Plugins > Local plugins > Credly Integration > Badge templates.';
$string['notification:body'] = 'Hi {$a->firstname},

Congratulations on successfully completing {$a->coursename}.

You have earned your {$a->badgename} digital badge.

Click the link below to access your digital badge through Credly:
{$a->badgeurl}

You can share your digital badge on LinkedIn, add it to your email signature or include it in your professional portfolio.

Congratulations on your achievement!';
$string['notification:bodyhtml'] = '<p>Hi {$a->firstname},</p>
<p>Congratulations on successfully completing {$a->coursename}.</p>
<p>You have earned your <strong>{$a->badgename}</strong> digital badge.</p>
<p>Click the link below to access your digital badge through Credly:<br><a href="{$a->badgeurl}">{$a->badgeurl}</a></p>
<p>You can share your digital badge on LinkedIn, add it to your email signature or include it in your professional portfolio.</p>
<p>Congratulations on your achievement!</p>';
$string['notification:linkname'] = 'Access your digital badge';
$string['notification:small'] = 'You have earned your {$a->badgename} digital badge.';
$string['notification:subject'] = 'Congratulations! You have earned your digital badge';
$string['notifymapping'] = 'Notify students';
$string['notifymapping_desc'] = 'Send the student a Moodle notification with the link to their badge';
$string['notifystudents'] = 'Student notifications';
$string['notifystudents_desc'] = 'Send students a Moodle notification (email and/or popup, following their messaging preferences) with the link to their badge once it is issued. Teachers can also turn this off for each badge mapping.';
$string['organisationid'] = 'Organisation ID';
$string['organisationid_desc'] = 'The Credly organisation ID (a UUID), shown in Credly under Organisation settings > Developers.';
$string['passcriteria'] = 'Pass criteria';
$string['passmode'] = 'Passing grade';
$string['passmode:activity'] = 'Use the activity\'s grade to pass';
$string['passmode:custom'] = 'Use a custom passing percentage';
$string['passmode_help'] = 'Choose whether the badge is earned at the "Grade to pass" set in the activity settings, or at a percentage of the maximum grade set here.';
$string['passpercent'] = 'Passing percentage';
$string['passpercent_help'] = 'The minimum grade, as a percentage of the maximum grade, needed to earn the badge. For example 80 means 80% or higher earns the badge and 79.99% does not.';
$string['passpercentvalue'] = '{$a}% or higher';
$string['pluginname'] = 'Credly Integration';
$string['privacy:metadata:credly'] = 'To issue a digital badge, the student\'s name and email address are sent to Credly, which creates the badge and may contact the student about it.';
$string['privacy:metadata:credly:earnerid'] = 'A pseudonymous identifier made from the site and the user ID, used to prevent duplicate badges.';
$string['privacy:metadata:credly:email'] = 'The student\'s email address.';
$string['privacy:metadata:credly:firstname'] = 'The student\'s first name.';
$string['privacy:metadata:credly:lastname'] = 'The student\'s last name.';
$string['privacy:metadata:issues'] = 'Records of Credly badges issued, or being issued, to students.';
$string['privacy:metadata:issues:badgeurl'] = 'Link to the badge on Credly.';
$string['privacy:metadata:issues:credlybadgeid'] = 'The badge ID returned by Credly.';
$string['privacy:metadata:issues:credlystate'] = 'Whether the student has accepted, rejected or not yet accepted the badge in Credly, or the badge was revoked.';
$string['privacy:metadata:issues:errormessage'] = 'Details of any error while issuing the badge.';
$string['privacy:metadata:issues:grade'] = 'The grade that earned the badge.';
$string['privacy:metadata:issues:itemname'] = 'The assessment that earned the badge.';
$string['privacy:metadata:issues:status'] = 'Issuance status.';
$string['privacy:metadata:issues:templatename'] = 'The name of the badge.';
$string['privacy:metadata:issues:timeaccepted'] = 'When the student accepted the badge in Credly.';
$string['privacy:metadata:issues:timeissued'] = 'When the badge was issued.';
$string['privacy:metadata:issues:userid'] = 'The student who earned the badge.';
$string['privacy:metadata:mappings'] = 'Course badge mappings.';
$string['privacy:metadata:mappings:usermodified'] = 'The user who last changed the mapping.';
$string['report'] = 'Badge issuance report';
$string['retry'] = 'Retry';
$string['retryall'] = 'Retry all failed ({$a})';
$string['retryallqueued'] = '{$a} request(s) queued for retry. They will be sent the next time cron runs.';
$string['retrynotpossible'] = 'Only failed requests can be retried.';
$string['retryqueued'] = 'Retry queued. It will be sent the next time cron runs. Credly is checked first, so the badge cannot be issued twice.';
$string['settings'] = 'Settings';
$string['settings:api'] = 'Credly API';
$string['settings:api_desc'] = 'All requests use HTTPS. Save these settings, then use <strong>Test API connection</strong> on the Badge templates page.';
$string['settings:intro'] = 'Issue Credly digital badges automatically when students pass mapped assessments. After saving the API settings, open <a href="{$a->templates}">Badge templates</a> to test the connection and synchronise templates, and the <a href="{$a->report}">Badge issuance report</a> to review issued badges.';
$string['settings:issuing'] = 'Issuing';
$string['settings:notifications'] = 'Notifications';
$string['showallcourses'] = 'Show all courses';
$string['status:cancelled'] = 'Cancelled';
$string['status:failed'] = 'Failed';
$string['status:issued'] = 'Issued';
$string['status:pending'] = 'Pending';
$string['status:processing'] = 'Sending';
$string['student'] = 'Student';
$string['suppresscredlyemail'] = 'Turn off Credly\'s own email';
$string['suppresscredlyemail_desc'] = 'Credly emails the student automatically when a badge is issued. When this is ticked, that Credly email (and its reminders) is suppressed so the student only receives the Moodle notification and does not get two emails. Untick it if you prefer Credly\'s email, and then consider turning off student notifications above.';
$string['syncok'] = '{$a} active badge template(s) synchronised from Credly.';
$string['synctemplates'] = 'Synchronise badge templates';
$string['task:catchup'] = 'Check for missed Credly badges';
$string['task:issuebadge'] = 'Issue Credly badge';
$string['task:refreshstates'] = 'Check Credly badge acceptance status';
$string['task:synctemplates'] = 'Synchronise Credly badge templates';
$string['templateid'] = 'Template ID';
$string['templates'] = 'Badge templates';
$string['templateunavailablelabel'] = '{$a} (unavailable)';
$string['testconnection'] = 'Test API connection';
$string['timeaccepted'] = 'Date accepted';
$string['unavailable'] = 'Unavailable';

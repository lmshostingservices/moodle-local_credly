# Credly Integration (local_credly)

Automatically issues [Credly](https://www.credly.com) digital badges to students who pass a nominated Moodle assessment.

- Works with any activity that writes a grade to the gradebook: Quiz, Assignment (including manual marking), LMS Labs AI Knowledge Check, Lesson, Workshop and others.
- Several assessment-to-badge mappings per course, each with its own pass mark (the activity's grade to pass, or a custom percentage such as 80%).
- Requests to Credly run in background tasks, so submitting or marking an assessment is never slowed down.
- Each student receives each badge only once, however many attempts they make. Timeouts and retries can't create duplicate badges.
- An administrator report lists every badge request, with a Retry button for failed ones.
- Nothing is hard coded. All credentials are entered in the site settings and are visible only to site administrators.

Requires Moodle 4.1 or later. Tested on Moodle 4.5 LTS, 5.0 and 5.1.

## Installation

1. Go to **Site administration > Plugins > Install plugins** and upload `local_credly.zip`, or unzip it into `<moodle>/local/credly`.
2. Complete the upgrade at **Site administration > Notifications**.
3. Make sure cron runs at least every minute. Badges are sent by cron.

## Configuration (site administrator)

**Site administration > Plugins > Local plugins > Credly Integration > Settings**

| Setting | What to enter |
|---|---|
| Enable Credly integration | Tick when you are ready to issue badges. |
| Credly environment | Use *Sandbox* with a Credly sandbox organisation for testing, and *Production* for real badges. *Demo* simulates Credly inside Moodle so you can try the plugin without a Credly account (see below). |
| Organisation ID | In Credly, go to Organisation settings > Developers. |
| Authorization token | In Credly, go to Organisation settings > Developers > API tokens. The token needs permission to read templates and issue badges. Credly tokens expire after 180 days by default. |
| Student notifications | Sends the "Congratulations! You have earned your digital badge" Moodle notification. The student's messaging preferences decide whether it arrives by email, popup or both. |
| Turn off Credly's own email | Credly emails the earner automatically when a badge is issued. Leave this ticked so students get only the Moodle notification and not two emails. |
| Default passing percentage | Used as the default when teachers add a mapping (80). |
| Automatic retries | How often a request is retried when Credly is down, times out or rate limits (5 minutes, then 10, 20 and so on). |

Then open **Credly Integration > Badge templates** and:

1. Click **Test API connection**. The page reports how many badge templates the organisation has.
2. Click **Synchronise badge templates**. Active templates become available to teachers. A scheduled task also refreshes the list every night. Templates that are archived or deleted in Credly are marked *Unavailable*, and no new badges are issued from them.

## Demo mode

Set **Credly environment** to *Demo* and tick **Enable Credly integration**. The organisation ID and token are not needed. Nothing is sent to Credly, no Credly email is sent and no real badge is created.

- Test API connection and Synchronise badge templates work with four demo templates (one archived).
- Badges issued in Demo mode open a *Demo badges* page in Moodle instead of Credly. Administrators find the list and a reset button at Credly Integration > Demo badges.
- A student whose email is `outage@example.com` meets three simulated Credly outages before the badge is issued, to show automatic retries.

When you switch to Sandbox or Production, synchronise templates again and update course mappings that use demo templates.

## Configuration (course)

Teachers with *local/credly:managecourse* (editing teachers and managers by default) open **Course > More > Credly badges > Add badge mapping**:

- **Assessment**: the graded activity.
- **Credly badge template**: one of the synchronised templates.
- **Passing grade**: the activity's *Grade to pass*, or a custom percentage. For example, with 80, a grade of 80% earns the badge and 79.99% does not.
- **Issue automatically** and **Notify students**: on or off for this mapping.

Only grades recorded after a mapping is created count, so adding a mapping doesn't issue badges for attempts made earlier.

## How issuing works

1. A grade is saved (quiz submission, assignment marking, gradebook override, or AI Knowledge Check result). Moodle fires `\core\event\user_graded`.
2. The observer checks the mapped pass criteria. If the student passed, it creates a *Pending* record and queues an ad hoc task.
3. The task checks the student again: the account is active, the grade still passes, the email is valid and the template is available. It then posts to `POST /v1/organizations/{org}/badges` over HTTPS with the student's first name, last name and email, the template ID, `issued_at`, a pseudonymous `issuer_earner_id`, and `suppress_badge_notification_email`.
4. The plugin stores the Credly badge ID and link, marks the record *Issued* and sends the notification.

Duplicate protection:

- A unique database key allows one record per student per template.
- If a request timed out or was interrupted, the plugin searches Credly for an existing badge before it posts again.
- If Credly answers that the student already has the badge, that badge is recorded instead of failing.

Errors:

- Outages (5xx), timeouts and rate limiting (429) are retried automatically.
- Invalid credentials, deleted templates and invalid emails are marked *Failed* with the reason.
- Every unsuccessful API call is logged in `local_credly_log`. The token is never logged.
- Failed records can be retried from **Credly Integration > Badge issuance report**, one at a time or all together. CSV and Excel downloads are available from the same page.

A scheduled task, *Check for missed Credly badges*, runs every 30 minutes. It picks up any passing grade whose event was missed and recovers requests interrupted part way through.

## Credly acceptance status

Credly issues every badge as *pending*; the earner accepts it on Credly. Every hour the task *Check Credly badge acceptance status* asks Credly for the state of each issued badge (pending, accepted, rejected or revoked) and records it, with the date accepted. Accepted badges are checked again weekly so revocations show up. The badge issuance report shows the Credly status, filters by it and includes it in downloads.

## Capabilities

| Capability | Default |
|---|---|
| local/credly:managecourse | Editing teacher, Manager |
| local/credly:viewreport | Manager |
| local/credly:retry | Manager |

API settings and the template page need *moodle/site:config*.

## Privacy

The plugin implements the Moodle Privacy API. It stores badge records per course, and it declares that first name, last name and email are sent to Credly.

## Testing against a mock server

Developers can point the plugin at a test server from `config.php` (HTTPS only):

```php
$CFG->local_credly_apibaseurl = 'https://localhost:8443/v1';
```

Run the unit tests with `vendor/bin/phpunit --testsuite local_credly_testsuite`.

=== Technician Job & Workflow Tracker ===
Contributors: sujoysen19
Tags: field service, job tracker, technician portal, service workflow, work order
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage service jobs, technician assignments, customizable step-by-step workflows, mandatory photo proofs, and real-time job progress in WordPress.

== Description ==
**Technician Job & Workflow Tracker** is a standalone field service and work order management plugin built natively for WordPress. Designed for HVAC/AC servicing, plumbing, CCTV installation, electrical repair, appliance maintenance, home cleaning, and IT support businesses, it connects your office dispatchers with field technicians without requiring external SaaS subscriptions or third-party APIs.

= Video Tutorial =
Watch the full setup and walkthrough tutorial (1-Click Demo Pack, workflows, technician portal, and mandatory photo proof):

https://www.youtube.com/watch?v=Mo8IZn7vRnk

= Key Features =
* **Reusable Workflow Templates & 1-Click Demo Pack:** Build unlimited service checklists with step reordering and required/optional flags, or click **Import Demo Pack** on the Overview dashboard to populate 3 sample workflows, 2 technicians, and 3 assigned jobs in one click.
* **Dynamic Custom Fields Per Workflow:** Capture service-specific details using 7 field types (Text, Textarea, Number, Date, Email, Select Dropdown, Checkbox).
* **Complete Job Dispatching & Priority Tracking:** Assign technicians, set job priorities (Low, Normal, High, Urgent), filter/search jobs, and export records to CSV.
* **Mobile-First Frontend Technician Portal (`[technician_job_portal]`):** Technicians log into a clean, responsive portal restricted strictly to their assigned jobs—never exposing `wp-admin`.
* **Mandatory Service Photo Verification:** Enforce minimum photo upload requirements before a technician can mark a job completed.
* **Chronological Audit Log & Customer Sign-Off:** Every action (job creation, technician assignment, step check/uncheck, notes, photo uploads, status overrides) is logged with user and timestamp, alongside customer confirmation records.
* **Full Admin Control & Clean Uninstall:** Edit or deactivate technicians, reopen completed jobs, reset test data anytime, or enable complete data removal on uninstall.

== Installation ==
1. Upload the `technician-job-workflow-tracker` folder to `/wp-content/plugins/` or upload `technician-job-workflow-tracker.zip` via **Plugins -> Add New -> Upload Plugin**.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Create a new WordPress Page (for example, "Technician Portal"), add the `[technician_job_portal]` shortcode, and publish the page.
4. Go to **Job Tracker -> Settings**, select your Technician Portal page, configure your Job ID prefix and photo requirements, and click **Save Settings**.

== Frequently Asked Questions ==
= Can technicians access the WordPress admin dashboard? =
No. Users with the `tjwt_technician` role are automatically redirected to the frontend Technician Portal upon login and are blocked from accessing `/wp-admin/` unless an administrator explicitly grants override access.

= Does this plugin require any external API keys or paid SaaS accounts? =
No. All workflows, jobs, technician accounts, uploaded service photos, and audit logs are stored natively inside your WordPress database and Media Library.

= How do I wipe test data or clean up on uninstall? =
Go to **Job Tracker -> Settings**. You can enable **Remove all plugin data when uninstalled** or use the **Reset Plugin Data (Fresh Start)** tool at the bottom of the Settings page.

== Screenshots ==
1. Service Overview dashboard with live job statistics, 1-click Demo Pack importer, and recent jobs.
2. Reusable Workflow Template builder with step ordering and custom fields.
3. Service Job detail view with interactive admin step controls, photo gallery, and chronological audit log.
4. Mobile-friendly frontend Technician Portal login and active job checklist.
5. Technician management screen for adding, editing, and deactivating technician accounts.
6. Service Job creation and editing form with dynamic workflow custom fields.
7. Frontend Technician Portal showing assigned jobs and progress bars.
8. Mandatory service photo upload and verification view in the Technician Portal.
9. Plugin Settings page with portal selection, photo limits, notifications, and fresh-start reset tool.

== Changelog ==
= 1.0.0 =
* Initial release of Technician Job & Workflow Tracker.
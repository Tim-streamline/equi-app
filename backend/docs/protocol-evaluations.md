# EquiBoost evaluation

The evaluation notice is an additional Home card above intake and protocol cards;
the daily protocol action remains available. It opens 14 days before the last
scheduled day. End date = owner start date + total scheduled weeks - 1 day,
using the longest phase week if that exceeds the protocol total. Unstarted,
unpublished, paused and archived protocols do not open an evaluation. Owners
can send an evaluation through the seventh calendar day after the last
protocol day, inclusive. A visible follow-up recommendation qualifies for the
discount through the same day. The API supplies the inclusive local date and
the exact expiry at the following midnight in Europe/Amsterdam. Price is read
from the admin EquiBoost price.

This feature does not create purchases, payments, renewal requests or new
protocols. The follow-up page is informational and explicitly directs users to
contact their therapist outside checkout. There is no payment integration.

Questions are managed in `/admin/evaluation-questions`: edit, add, order,
deactivate/remove and reactivate. At least one active question remains. Questions
are all required on submission. Drafts may be incomplete.

A question snapshot is stored with the first draft/submission. Future catalog
edits apply to new evaluations; old answers keep their original question text.
A version check rejects stale first-time submissions if the catalog changed
after the user opened it. Stable question IDs, not labels, identify answers.

Only the active horse's owner can read/write their evaluation. Submitted records
appear in the horse detail page (all protocols grouped together) and protocol
detail/editor. Drafts are not exposed in the therapist view. The app asks the
owner to confirm before sending. Submission makes answers and photos
read-only, and the therapist can still update the advice. Published advice
stays visible when the automatic advice setting is turned off. The invitation
and evaluation reminders use the same deadline as the app.

Admin can export submitted evaluations with their answers as PDF from the horse's
page. Exports use the stored question snapshot, never the live catalog.
Horse/protocol consistency is checked by the PDF route. No photo/file uploads or
remote document resources are part of the evaluation PDF.

Deployment requires migration `2026_11_18_000004_create_protocol_evaluations.php`
before the new backend/admin code. It initializes six editable default questions.
Migration `2026_12_02_000001_record_health_evaluation_advice_publication.php`
records publication for confirmed and currently visible advice and adds the
publication timestamp for new evaluations.
Run `php artisan test --filter=ProtocolEvaluationTest` in the PHP/PostgreSQL
environment, including PDF generation and authorization checks.

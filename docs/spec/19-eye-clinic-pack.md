# 19 — Business Packs: Eye Clinic (first client), Generic, General Clinic

Packs are **seeders that emit a manifest** (03). Nothing below may appear as code literals outside `database/seeders/Packs/*`.

---
## A. `generic` pack (default for any business)
- Terminology: person = Customer, appointment = Booking, visit = Visit, practitioner = Staff, order = Order.
- Entities: core + `order` (pipeline: new → in_progress → ready → completed / cancelled).
- Workflows: booking confirmation & reminders, no-show follow-up, order ready notice, birthday, feedback survey, win-back (no visit in 90 days).
- Recurring: weekly staff schedule digest; monthly inactive-customer enrolment.
- Dashboards: today's bookings, messages 7d, delivery rate, wallet, orders ready.

## B. `general_clinic` pack (minimal second clinical pack — proves extensibility)
Terminology Patient/Appointment/Doctor; fields: allergies note (clinical), insurance; workflows: appointment reminders, lab results ready (custom event `custom.lab_results_ready`), follow-up after visit, vaccination schedule recurring.

---
## C. `eye_clinic` pack

### C1. Terminology
person = Patient · appointment = Appointment · visit = Visit · practitioner = Optometrist · branch = Clinic · order = Spectacle Order

### C2. Person extra fields
`occupation` (text), `wears_spectacles` (bool), `wears_contact_lenses` (bool), `diabetic` (bool, clinical), `glaucoma_patient` (bool, clinical), `family_history_glaucoma` (bool, clinical), `insurance_scheme` (select, editable list: NHIF/SHA, AAR, Jubilee, Britam, CIC, Madison, Old Mutual, Cash, Other), `insurance_member_no` (encrypted), `referred_by` (relation contact).

### C3. Custom entities
1. **Prescription (`rx`)** — child of person (+ visit): `rx_date`, `rx_type` (spectacles|contact_lenses), composite `od` and `os` each `{sphere (−30..+30 step .25), cylinder (−10..0 step .25), axis (0–180), add (0..+4 step .25), prism, base (BI/BO/BU/BD), va_unaided, va_aided (6/60…6/5 choices)}`, `pd_distance`, `pd_near`, `lens_recommendation` (single vision, bifocal, progressive, office/computer, reading), `coatings` (multi: anti-reflective, blue light filter, photochromic, scratch resistant, tint, polarised), `expiry_date` (default expression `rx_date + P1Y`), `prescriber` (user), `notes`. All clinical.
2. **Spectacle Order (`spectacle_order`)** — pipeline: `ordered → sent_to_lab → in_lab → quality_check → ready_for_collection → collected`; side: `remake, cancelled`. SLA `in_lab` P5D. Fields: `number` (format `SO-{YYYY}-{SEQ:5}`), `rx_id`, `frame_brand`, `frame_model`, `frame_colour`, `frame_source` (in-house|own frame), `lens_type`, `lab` (relation contact type lab), `promised_date`, `total_amount`, `deposit_paid`, `amount_paid`, `balance` (computed), `payment_status` (computed: unpaid|partial|paid), `collected_at`, `collected_by`, `warranty_until` (default collected_at + P1Y).
3. **Contact Lens Supply (`cl_supply`)**: `brand`, `product`, `modality` (daily, 2-weekly, monthly, quarterly, yearly), `boxes_od`, `boxes_os`, `supply_start_date`, `next_due_at` (computed from modality × boxes), `solution_brand`, `auto_reorder_offer` (bool).
4. **Procedure (`procedure`)**: `procedure_type` (cataract surgery, YAG capsulotomy, pterygium excision, glaucoma surgery, LASIK referral, intravitreal injection, other), `eye` (OD/OS/OU), `procedure_date`, `surgeon`, `facility`, `post_op_plan` (standard cataract, glaucoma, custom), `next_review_at`.
5. **Eye Medication Plan (`eye_medication`)**: `medication_name` (clinical), `eye`, `times_per_day`, `times` (multi time), `start_date`, `end_date`, `reminders_enabled` (bool), `channel` (sms|email).

### C4. Visit fields
`visit_type` (comprehensive exam, CL fitting, CL review, spectacle collection, post-op review, glaucoma review, diabetic retinopathy screening, paediatric exam, dry eye, low vision, visual field, OCT), `iop_od`, `iop_os` (clinical), `diagnosis_codes` (clinical multi, editable list), `outcome` (rx issued, no change, referred, follow-up required), `recall_interval` (P3M, P6M, P1Y, P2Y) → `recall_due_at`.

### C5. Appointment types
Same list as visit types with durations (exam 30m, CL fitting 45m, collection 10m, post-op 15m, OCT 20m…) and prep instructions (e.g. "Bring your current glasses and any eye drops you use"; "Do not drive after dilation").

### C6. Roles (permission matrix data)
Owner (all) · Clinic Admin (all except billing.manage/roles.manage) · Optometrist (records, clinical, appointments, messages.send, workflows.view) · Ophthalmologist (same + procedures) · Optical Technician (orders pipeline, messages.send) · Receptionist (people non-clinical, appointments, messages.send, inbox, orders stage ready/collected, no clinical.view) · Viewer.

### C7. Menu
Dashboard · Today · Calendar · Patients · Spectacle Orders (Kanban) · Recalls Due · Contact Lens Refills · Messages ▸ (Quick Send, Inbox, Campaigns, Scheduled, Outbox) · Automations ▸ (Workflows, Recurring, Trigger Points) · Address Book ▸ (Contacts, Groups) · Reports · Integrations · Settings.

### C8. List views / segments
Ready for collection · Uncollected > 7 days · Recalls due (next 30 days, no future appointment) · Overdue recalls · CL refills due (14 days) · Post-op this week · Diabetic patients due screening · Glaucoma patients · Birthdays this week · No-shows (30 days) · Balances outstanding.

### C9. Dashboards
Owner/Admin: today's appointments + confirmation %, ready for collection count & oldest age, revenue at risk (uncollected balances), recalls due this month, recall conversion 90d, no-show rate 30d, SMS/email delivery 7d, wallet + days left, active workflow runs, top failing reasons.
Receptionist: Today board, unconfirmed tomorrow, ready for collection, inbox unread, my tasks.
Optometrist: my appointments today, my patients due review, rx expiring.

### C10. Templates (SMS + email; English & Swahili in seeder — write proper Swahili)
`appt_booked, appt_reminder_2d, appt_reminder_same_day, appt_confirmed_ack, appt_reschedule_ack, appt_cancelled, no_show_followup, specs_ready, specs_uncollected_7d, specs_uncollected_30d, payment_received_receipt, annual_recall, recall_second_notice, cl_refill_due, cl_order_ack, postop_day1, postop_week1, postop_month1, eye_drops_reminder, diabetic_screening_recall, birthday, feedback_survey, feedback_thanks_review, feedback_low_score_staff_alert (staff), rx_expiring, warranty_expiring`.
Rules: no diagnosis or medication names in default bodies; confirm keywords via `{{reply_keywords.confirm}}`; Paybill via `{{integration.mpesa.paybill}}`.
Email versions: appointment confirmation with `.ics` + map link + prep card; spectacles ready with order summary card; recall with booking button.

### C11. Workflows (graphs in seeder; all editable)
1. **Appointment confirmation & reminders** — trigger appointment.booked/rescheduled (restart_if_running) → send `appt_booked` (SMS; email if address) → wait_until `starts_at − P2D` → wait_window 09:00–18:00 → `appt_reminder_2d` → wait_for_reply 24h: confirm → set confirmation=confirmed + ack; reschedule → task "Call to reschedule" (Receptionist) + ack; decline → cancel appointment? (config: create task instead) ; timeout → wait_until morning of appointment → `appt_reminder_same_day`. Goal: appointment cancelled → end.
2. **No-show recovery** — appointment.no_show → wait PT2H window → `no_show_followup` → reply R → task; timeout P2D → if no future appt → second nudge after P7D.
3. **Spectacles ready & collection chase** — record.stage_changed to ready_for_collection → `specs_ready` (+ M-Pesa STK offer if balance > 0, config) → wait_for_event stage=collected (P7D) → `specs_uncollected_7d` → wait P23D → `specs_uncollected_30d` + staff alert → end. On collected → wait P3D → feedback survey.
4. **Payment received** — payment.received (M-Pesa C2B matched to order) → update amount_paid → `payment_received_receipt`.
5. **Annual recall** — date trigger `visit.recall_due_at − P14D` (latest visit) → condition no future appointment → `annual_recall` (email+SMS) → wait P30D → still none → `recall_second_notice` → end. Goal: appointment.booked.
6. **Contact lens refill** — date `cl_supply.next_due_at − P7D` → `cl_refill_due` → reply ORDER → task + `cl_order_ack`; timeout P5D → reminder.
7. **Post-op care** — record.created procedure type cataract → wait_until procedure_date + P1D @09:00 → `postop_day1` → +P6D `postop_week1` (if no review appointment → task) → +P23D `postop_month1`.
8. **Eye drops adherence** — record.created eye_medication with reminders_enabled → `create_recurring_schedule` (per_person, times × daily until end_date, quiet-hours exempt per patient-chosen times) → end.
9. **Diabetic screening** — schedule monthly 1st 09:00 + segment "diabetic & last eye exam > 11 months" → `diabetic_screening_recall`.
10. **Birthday** — date anniversary `person.date_of_birth` @08:30, category marketing → `birthday`.
11. **Post-visit feedback** — visit.completed → wait PT3H window → `feedback_survey` (1–5) → ≤2 staff alert; ≥4 `feedback_thanks_review` with review link.
12. **Rx expiry** — date `rx.expiry_date − P30D` → condition no future appointment → `rx_expiring`.
13. **Frame warranty** — date `spectacle_order.warranty_until − P14D` → `warranty_expiring` (marketing).

### C12. Recurring schedules
Weekly: Monday 07:30 SMS each optometrist their week's appointment count; Daily 07:00 email Clinic Admin "today's list"; Monthly 1st: enrol "Overdue recalls" segment into Recall workflow.

### C13. Eye-specific screens (all generic components fed by metadata)
Spectacle Orders Kanban with SLA colours and balance badges · Rx entry form (composite OD/OS grid) and Rx history compare (arrows for change) · printable Rx PDF and order job ticket PDF (PDF templates in DB) · Recalls Due list with bulk enrol.

### C14. Sample data (`--mode=full` only)
2 branches, 6 users, 300 patients (Kenyan names, valid-format fake numbers in a reserved test range), 600 visits, 150 appointments next 30 days, 80 orders across stages, 40 CL supplies, 15 procedures.

# مخطط قاعدة البيانات (ERD مبسّط)

```
users ──┬──< tenant_memberships >── tenants ──< tenant_domains
        │                              │  └──< tenant_branding
        │                              ├──< tenant_subscriptions >── subscription_plans
        │                              ├──< tenant_usage
        │                              └──< teacher_profiles
        │
        ├──< roles >──< role_permissions >── permissions
        ├──< invitations
        ├──< login_history / user_sessions
        ├──< student_profiles
        ├──< parent_profiles ──< guardian_relationships >── users (student)
        │
        ├──< courses ──┬──< course_sections ──< lessons ──< lesson_resources
        │              ├──< lessons
        │              └──< course_enrollments >── users
        │
        ├──< groups ──< group_memberships
        ├──< live_sessions ──< meeting_participants
        ├──< attendance_records
        ├──< assignments ──< assignment_submissions
        │
        ├──< question_banks ──< questions ──< exam_questions >── exams
        │                                              └──< exam_attempts ──< exam_answers
        │
        ├──< invoices ──< payments ──< payment_events
        │        │           └──< refunds
        │        └──< ledger_entries ──< commissions / settlements
        ├──< teacher_balances
        ├──< coupons ──< coupon_redemptions
        │
        ├──< conversations ──< conversation_participants / messages
        ├──< announcements / notifications / notification_templates
        │
        ├──< knowledge_sources ──< document_chunks
        ├──< ai_conversations ──< ai_messages ; ai_providers ; ai_usage
        └──< video_assets ──< video_playback_sessions

leads · support_tickets ──< support_messages · referrals · reviews · certificates
platform_settings · platform_audit_logs · media_assets · storage_usage
```

## قواعد مهمة

- كل جدول عمل (education/classes/assessment/finance/communication/ai_video/crm) فيه `tenant_id`
  مع FK `cascadeOnDelete` إلى `tenants`.
- `students.user_id` و`student_user_id` في الجداول المرتبطة تشير إلى `users` (وليس جدولًا وسيطًا).
- `exam_attempts` فريدة منطقيًا بـ (`exam_id`, `student_user_id`, رقم المحاولة).
- `payment_events.provider_event_id` فريد → idempotency.
- `ledger_entries` غير قابلة للحذف: التصحيح بقيد عكسي.

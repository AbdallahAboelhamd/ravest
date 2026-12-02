# Full ERD — كل الجداول في المشروع

> ملف ERD موحد لكل الجداول في الـ 7 خطوات. آخر تحديث: 2026-11-29

```mermaid
erDiagram
    %% Identity
    users ||--o{ roles : has
    users ||--o{ otp_codes : has
    users ||--o{ devices : has
    users ||--o{ addresses : has
    users ||--o{ laundries : owns
    users ||--o{ drivers : is
    users ||--o{ laundry_staff : works_at
    users ||--o{ payout_accounts : has
    users ||--o{ wallets : owns
    users ||--o{ referral_codes : has
    users ||--o{ notifications : receives
    users ||--o{ policy_acceptances : accepts
    users ||--o{ support_tickets : creates
    users ||--o{ ratings : gives
    users ||--o{ complaints : files
    users ||--o{ audit_logs : creates

    %% Catalog
    laundries ||--o{ laundry_staff : has
    laundries ||--o{ services : offers
    laundries ||--o{ laundry_extras : has
    laundries ||--o{ offers : has
    laundries ||--o{ laundry_zones : covers
    laundries ||--o{ service_prices : defines
    laundries ||--o{ orders : receives
    laundries ||--o{ invoices : generates
    laundries ||--o{ daily_stats : tracked_in

    service_zones ||--o{ laundry_zones : covered_by
    service_zones ||--o{ orders : delivers_to
    categories ||--o{ services : categorizes
    garment_types ||--o{ service_prices : used_in

    %% Orders
    orders ||--o{ order_items : contains
    orders ||--o{ order_extras : contains
    orders ||--o{ order_status_history : tracks
    orders ||--o{ order_pickups : has
    orders ||--o{ order_deliveries : has
    orders ||--o{ order_price_adjustments : has
    orders ||--o{ laundry_order_notes : has
    orders ||--o{ laundry_cycles : has
    orders ||--o{ offer_redemptions : uses
    orders ||--o{ payments : has
    orders ||--o{ order_settlements : settled_in
    orders ||--o{ invoices : generates
    orders ||--o{ ratings : rated
    orders ||--o{ complaints : has
    orders ||--o{ daily_stats : counted_in

    services ||--o{ order_items : used_in
    garment_types ||--o{ order_items : of_type
    laundry_extras ||--o{ order_extras : of_type
    offers ||--o{ offer_redemptions : redeemed_by

    %% Logistics
    drivers ||--o{ driver_documents : has
    drivers ||--o{ driver_job_offers : receives
    drivers ||--o{ driver_assignments : assigned_to
    drivers ||--o{ driver_locations : tracks
    drivers ||--o{ payouts : receives
    drivers ||--o{ ratings : rated
    drivers ||--o{ daily_stats : tracked_in

    driver_job_offers ||--o{ driver_assignments : results_in
    driver_assignments ||--o{ order_pickups : references
    driver_assignments ||--o{ order_deliveries : references

    %% Billing (cash model v0.2 — platform fee only; order money is physical cash)
    payments ||--o{ wallet_transactions : funds
    payments ||--o{ invoices : generates
    wallets ||--o{ wallet_transactions : ledger
    wallets ||--o{ payouts : debited

    %% Engagement
    referral_codes ||--o{ referrals : generated_from
    referrals ||--o{ point_transactions : awards
    orders ||--o{ point_transactions : redeems
    support_tickets ||--o{ support_messages : has

    %% Admin
    settings ||--o{ audit_logs : modified
    audit_logs ||--o{ audit_logs : reviews

    %% Tables

    users {
        bigint id PK
        string name
        string email unique
        timestamp email_verified_at
        string phone nullable unique
        string password
        string avatar
        string locale "ar|en"
        string status "active|pending|suspended"
        json notification_preferences
        timestamps
        softDeletes
    }

    roles {
        bigint id PK
        string name "customer|driver|laundry_owner|laundry_staff|admin|admin_staff"
        string guard_name
    }

    model_has_roles {
        bigint role_id FK
        bigint model_id
        string model_type
    }

    otp_codes {
        bigint id PK
        string email
        string purpose "register|reset_password|verify_email|login"
        string code_hash
        timestamp expires_at
        int attempts
        timestamp consumed_at
        string ip
        timestamp created_at
        INDEX(email, purpose)
    }

    devices {
        bigint id PK
        bigint user_id FK
        string fcm_token unique
        string platform "ios|android|web"
        string device_id
        timestamp last_used_at
    }

    addresses {
        bigint id PK
        bigint user_id FK
        string label "home|work|other"
        string line1
        string line2
        string city
        string district
        decimal lat
        decimal lng
        boolean is_default
        bigint service_zone_id nullable
        softDeletes
    }

    laundries {
        bigint id PK
        bigint owner_id FK
        string name_ar
        string name_en
        string slug unique
        string logo
        string phone
        string email
        string address_line
        decimal lat
        decimal lng
        json working_hours
        boolean is_open
        string status "pending|approved|rejected|suspended"
        decimal rating_avg
        int rating_count
        softDeletes
    }

    laundry_staff {
        bigint id PK
        bigint laundry_id FK
        bigint user_id FK
        string role "manager|staff"
        json permissions null=full
        UNIQUE(laundry_id, user_id)
    }

    service_zones {
        bigint id PK
        string city
        string district
        decimal center_lat
        decimal center_lng
        decimal radius_km
        decimal pickup_fee
        decimal delivery_fee
        json polygon nullable
        boolean is_active
    }

    laundry_zones {
        bigint id PK
        bigint laundry_id FK
        bigint service_zone_id FK
        decimal extra_fee
        UNIQUE(laundry_id, service_zone_id)
    }

    categories {
        bigint id PK
        string name_ar
        string name_en
        string icon
        int sort_order
        boolean is_active
    }

    services {
        bigint id PK
        bigint laundry_id FK
        bigint category_id FK
        string name_ar
        string name_en
        string unit "piece|kg|order"
        decimal min_order_amount
        int sort_order
        boolean is_active
        softDeletes
    }

    garment_types {
        bigint id PK
        string name_ar
        string name_en
        string icon
        int sort_order
        boolean is_active
    }

    service_prices {
        bigint id PK
        bigint laundry_id FK
        bigint service_id FK
        bigint garment_type_id nullable
        decimal price
        boolean is_active
        UNIQUE(service_id, garment_type_id)
    }

    laundry_extras {
        bigint id PK
        bigint laundry_id FK
        string name_ar
        string name_en
        decimal price
        string pricing_unit "per_order|per_piece"
        boolean is_active
    }

    offers {
        bigint id PK
        bigint laundry_id FK
        string name_ar
        string name_en
        string discount_type "percent|fixed"
        decimal value
        string code nullable
        timestamp starts_at
        timestamp ends_at
        int usage_limit
        int used_count
        int per_user_limit default 1
        boolean is_active
    }

    orders {
        bigint id PK
        string order_number unique nullable
        bigint customer_id FK
        bigint laundry_id FK
        string status "pending_payment|created|awaiting_laundry_accept|laundry_accepted|awaiting_pickup_driver|pickup_in_transit|picked_up|washing|ironing|ready|awaiting_delivery_driver|out_for_delivery|delivered|cancelled|returned"
        bigint pickup_address_id nullable
        bigint delivery_address_id nullable
        bigint pickup_zone_id nullable
        bigint delivery_zone_id nullable
        json pickup_address_snapshot
        json delivery_address_snapshot
        string contact_phone nullable
        timestamp pickup_scheduled_at
        timestamp delivery_scheduled_at
        timestamp estimated_ready_at nullable
        boolean is_urgent
        decimal estimated_total "cash invoice value"
        decimal final_total nullable "cash invoice value after weighing"
        decimal items_subtotal
        decimal extras_total
        decimal pickup_fee
        decimal delivery_fee
        decimal extra_fee
        decimal vat_amount nullable
        bigint offer_id nullable
        decimal offer_discount
        decimal points_discount
        decimal total "= cash_amount_due"
        decimal platform_fee "snapshot — admin setting platform.fee"
        decimal cash_amount_due "laundry total + zone leg fees — paid cash to driver"
        string payment_status "pending|paid|refunded — platform fee only"
        timestamp paid_at nullable "platform fee paid_at"
        timestamp platform_fee_paid_at nullable
        timestamp payment_expires_at nullable
        timestamp placed_at
        timestamp accepted_at nullable
        timestamp completed_at nullable
        timestamp cancelled_at nullable
        string cancelled_by_role nullable
        string cancel_reason nullable
        timestamp status_changed_at
        timestamp customer_confirmed_at nullable
        string idempotency_key
        string pickup_code encrypted
        string delivery_code encrypted
        text notes
    }

    order_items {
        bigint id PK
        bigint order_id FK
        bigint service_id FK
        bigint garment_type_id nullable
        string garment_name_ar snapshot
        string garment_name_en snapshot
        string name_ar snapshot
        string name_en snapshot
        int quantity
        int actual_quantity
        string unit "piece|kg|order"
        decimal unit_price snapshot
        decimal line_total
        text notes
        decimal weight_kg nullable
        decimal actual_weight_kg nullable
    }

    order_extras {
        bigint id PK
        bigint order_id FK
        bigint laundry_extra_id FK
        string name_ar snapshot
        string name_en snapshot
        decimal price snapshot
        string pricing_unit
        int quantity
    }

    order_status_history {
        bigint id PK
        bigint order_id FK
        string from_status nullable
        string to_status
        string actor_role "customer|driver|laundry_staff|admin|admin_staff|system"
        bigint actor_user_id nullable
        text note
        timestamp created_at
    }

    order_pickups {
        bigint id PK
        bigint order_id FK
        bigint driver_assignment_id nullable
        timestamp received_at nullable
        int pieces_count nullable
        decimal weight_kg nullable
        timestamp handed_to_laundry_at nullable
        timestamp laundry_received_at nullable
        bigint laundry_received_by nullable
        int code_attempts default 0
        json photos
        decimal cash_collected_amount nullable "driver confirmed cash received from customer"
        decimal cash_handed_amount nullable "cash minus driver leg fees — handed to laundry"
        timestamp cash_collected_at nullable
        timestamp cash_handed_to_laundry_at nullable
        text condition_notes nullable
        UNIQUE(order_id)
    }

    order_deliveries {
        bigint id PK
        bigint order_id FK
        bigint driver_assignment_id nullable
        timestamp delivered_at nullable
        timestamp verified_at nullable
        string signature_url nullable
        int code_attempts default 0
        json photos
        UNIQUE(order_id)
    }

    order_price_adjustments {
        bigint id PK
        bigint order_id FK
        bigint staff_id nullable
        decimal old_total
        decimal new_total
        string reason
        string status "pending_customer|approved|rejected|auto_approved"
        timestamp decided_at nullable
        timestamp created_at
    }

    laundry_order_notes {
        bigint id PK
        bigint order_id FK
        bigint staff_id nullable
        text note
        timestamp created_at
    }

    laundry_cycles {
        bigint id PK
        bigint order_id FK
        string stage "received|inspecting|washing|ironing|packing|ready"
        bigint staff_id nullable
        timestamp started_at
        timestamp ended_at nullable
    }

    offer_redemptions {
        bigint id PK
        bigint offer_id FK
        bigint user_id FK
        bigint order_id FK
        timestamp redeemed_at
        timestamp released_at nullable
        UNIQUE(offer_id, user_id, order_id)
    }

    drivers {
        bigint id PK
        bigint user_id unique
        string vehicle_type "motorcycle|car|van"
        string plate_number
        string availability "online|offline"
        string status "pending|approved|suspended|rejected"
        decimal last_lat nullable
        decimal last_lng nullable
        timestamp last_seen_at nullable
        decimal rating_avg
        int rating_count
        softDeletes
    }

    driver_documents {
        bigint id PK
        bigint driver_id FK
        string type "national_id|license|vehicle_registration|insurance"
        string file_path private disk
        string status "pending|approved|rejected"
        bigint reviewed_by nullable
        timestamp reviewed_at nullable
        timestamp expires_at nullable
        string rejection_reason nullable
        UNIQUE(driver_id, type, is_current)
    }

    driver_job_offers {
        bigint id PK
        bigint order_id FK
        bigint driver_id FK
        string leg "pickup|delivery"
        string status "sent|accepted|rejected|expired"
        timestamp sent_at
        timestamp responded_at nullable
        timestamp expires_at
        UNIQUE(order_id, leg, driver_id)
    }

    driver_assignments {
        bigint id PK
        bigint order_id FK
        bigint driver_id FK
        string leg "pickup|delivery"
        string status "assigned|en_route|arrived|completed|cancelled|rejected|expired"
        boolean is_active nullable
        string assigned_by "auto|manual"
        bigint assigned_by_user_id nullable
        bigint offer_id nullable
        timestamp assigned_at
        timestamp started_at nullable
        timestamp arrived_at nullable
        timestamp completed_at nullable
        timestamp cancelled_at nullable
        string cancelled_by_role nullable
        string cancel_reason nullable
        boolean driver_compensable nullable
        decimal trip_fee_snapshot nullable "cash model — zone leg fee (pickup_fee/delivery_fee)"
        decimal distance_km
        string distance_source "google|haversine_fallback"
        decimal weight_kg nullable
        decimal earned_amount nullable "leg fee (cash) — kept from collected cash"
        decimal trip_fee_snapshot nullable
        timestamp earned_calculated_at nullable
        timestamp trip_fee_paid_at nullable "auto-set on leg completion — fee retained from cash"
        timestamp trip_fee_confirmed_at nullable "auto-set on leg completion"
        UNIQUE(order_id, leg, is_active)
    }

    driver_locations {
        bigint id PK
        bigint driver_id FK
        bigint driver_assignment_id nullable
        decimal lat decimal(10,7)
        decimal lng decimal(10,7)
        timestamp recorded_at
        INDEX(driver_id, recorded_at)
    }

    payments {
        bigint id PK
        bigint order_id nullable
        bigint user_id nullable
        string type "charge|refund — platform fee only"
        string gateway string nullable
        string gateway_ref unique nullable
        bigint parent_payment_id nullable
        decimal amount
        decimal refunded_amount nullable
        string currency "SAR"
        string status "pending|paid|failed"
        timestamp paid_at nullable
        timestamp refunded_at nullable
        string failure_reason nullable
        json metadata
    }

    payment_webhook_events {
        bigint id PK
        string gateway
        string event_id
        json payload
        timestamp received_at
        timestamp processed_at nullable
        string status "pending|processed|failed"
        UNIQUE(gateway, event_id)
    }

    order_settlements {
        bigint id PK
        bigint order_id unique
        string status "pending|settled|reversed"
        timestamp settled_at nullable
        decimal platform_fee_collected "online revenue — the only platform income"
        decimal cash_amount_due "invoice total paid in cash"
        decimal cash_collected "driver-confirmed"
        decimal cash_handed_to_laundry "laundry-confirmed laundry price"
        decimal laundry_price
        decimal pickup_trip_fee_paid
        decimal delivery_trip_fee_paid
        decimal points_discount_borne_by_platform
        decimal platform_net "= platform_fee_collected"
    }

    wallets {
        bigint id PK
        string owner_type "driver|laundry|platform"
        bigint owner_id
        decimal pending_balance
        decimal available_balance
        string currency "SAR"
        timestamp last_activity_at
        UNIQUE(owner_type, owner_id)
    }

    wallet_transactions {
        bigint id PK
        bigint wallet_id FK
        bigint payment_id nullable
        decimal amount
        string type "credit|debit"
        string reason "settlement|payout|refund_clawback|adjustment"
        string reference_type "order|payout|commission"
        bigint reference_id NOT NULL
        decimal balance_after
        timestamp available_at nullable
        timestamp created_at
        UNIQUE(wallet_id, reference_type, reference_id, reason)
    }

    payout_accounts {
        bigint id PK
        string owner_type "driver|laundry"
        bigint owner_id
        string type "iban|bank_account"
        string account_number encrypted
        string bank_name nullable
        string account_holder_name encrypted
        string iban_last4
        string iban_hash
        string currency "SAR"
        boolean is_default
        boolean is_verified
        timestamp verified_at nullable
        bigint verified_by nullable
        UNIQUE(owner_type, owner_id, is_current)
    }

    commissions {
        bigint id PK
        string scope "platform|laundry|category"
        string type "percent|fixed"
        decimal value
        bigint category_id nullable
        bigint laundry_id nullable
        timestamp effective_from
        timestamp effective_to nullable
        boolean is_active
    }

    payouts {
        bigint id PK
        bigint wallet_id FK
        bigint payout_account_id FK
        json payout_account_snapshot
        string payee_type "driver|laundry"
        bigint payee_id FK
        decimal amount
        string currency "SAR"
        string status "pending|processing|paid|failed|cancelled"
        timestamp requested_at
        bigint requested_by
        timestamp processed_at nullable
        bigint processed_by nullable
        string reference nullable
        string failure_reason nullable
        string batch_reference nullable
    }

    invoices {
        bigint id PK
        bigint order_id nullable
        bigint laundry_id nullable
        string type "customer|laundry_commission"
        string invoice_number unique
        decimal subtotal
        decimal vat_amount nullable
        decimal total
        string status "draft|issued|paid|cancelled"
        timestamp issued_at nullable
        timestamp paid_at nullable
        string zatca_uuid nullable
        string zatca_qr nullable
        json metadata
    }

    ratings {
        bigint id PK
        bigint order_id FK
        string rater_type "customer"
        bigint rater_id FK
        string target_type "laundry|driver"
        bigint target_id FK
        int score 1-5
        text comment
        timestamp created_at
        UNIQUE(order_id, rater_type, target_type)
    }

    complaints {
        bigint id PK
        bigint user_id FK
        bigint order_id FK
        string category
        text description
        string status "pending|investigating|resolved|rejected"
        text resolution nullable
        string liability "laundry|driver|platform|none"
        json attachments "photo evidence"
        bigint refund_payment_id nullable
        timestamp resolved_at nullable
        bigint resolved_by nullable
    }

    referral_codes {
        bigint id PK
        bigint user_id FK
        string code unique
        int points_per_use
        int uses_count
        boolean is_active
        timestamp expires_at nullable
    }

    referrals {
        bigint id PK
        bigint referrer_id FK
        bigint referred_user_id unique
        bigint referral_code_id FK
        bigint order_id nullable
        string status "pending|qualified|rewarded|expired"
        timestamp rewarded_at nullable
    }

    point_transactions {
        bigint id PK
        bigint user_id FK
        int points
        string reason "referral_use|order_discount|expiry|admin_adjustment"
        string reference_type "order|referral"
        bigint reference_id nullable
        int balance_after
        timestamp expires_at nullable
        timestamp created_at
        UNIQUE(reason, reference_type, reference_id)
    }

    faqs {
        bigint id PK
        string category
        string question_ar
        string question_en
        string answer_ar
        string answer_en
        int sort_order
        boolean is_active
    }

    policies {
        bigint id PK
        string slug unique
        string title_ar
        string title_en
        text content_ar
        text content_en
        string version
        timestamp effective_from
        boolean is_current
    }

    policy_acceptances {
        bigint id PK
        bigint user_id FK
        string policy_id
        timestamp accepted_at
        string ip
        UNIQUE(user_id, policy_id)
    }

    support_tickets {
        bigint id PK
        bigint user_id FK
        string subject
        string category
        string status "open|in_progress|resolved|closed"
        string priority "low|medium|high|urgent"
        bigint created_by
        timestamp resolved_at nullable
        bigint resolved_by nullable
    }

    support_messages {
        bigint id PK
        bigint support_ticket_id FK
        string sender_type "user|admin"
        bigint sender_id FK
        text message
        json attachments
        timestamp created_at
    }

    notifications {
        bigint id PK
        bigint user_id FK
        string type
        string title_ar
        string title_en
        string body_ar
        string body_en
        json data
        timestamp read_at nullable
        timestamp created_at
        INDEX(user_id, read_at, created_at)
    }

    settings {
        bigint id PK
        string key unique
        json value
        string type "string|number|boolean|json"
        string group "general|commission|driver|laundry|payment|rating|support"
        string description nullable
        string unit nullable
        boolean is_public
        bigint updated_by nullable
        timestamps
    }

    audit_logs {
        bigint id PK
        bigint actor_user_id nullable
        string actor_role "customer|driver|laundry_staff|admin|admin_staff|system"
        string action
        string subject_type morph map
        bigint subject_id nullable
        json old_value nullable
        json new_value nullable
        string request_id nullable
        string ip nullable
        string user_agent nullable
        timestamp created_at
        INDEX(actor_user_id, actor_role, created_at)
        INDEX(subject_type, subject_id, created_at)
    }

    daily_stats {
        bigint id PK
        date date
        string scope "platform|laundry|zone"
        bigint scope_id nullable
        int orders_count
        int completed_count
        int cancelled_count
        decimal cash_gmv "sum of cash_amount_due — physical cash volume"
        decimal platform_fees "sum of platform_fee — the only platform revenue"
        decimal cash_collected "driver-confirmed cash received"
        UNIQUE(date, scope, scope_id)
    }
```

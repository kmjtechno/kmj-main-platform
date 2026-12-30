#!/usr/bin/env bash
# Synthetic pre-existing tenant + license rows survive a representative
# historic-to-current Laravel migration batch on the SAME isolated PG18 image.
# Only called from verify-postgres18-laravel.sh in its no-network CI container.
# Does NOT read customer data, connect to a live server, or alter an Email Engine.
set -Eeuo pipefail
umask 077

(( $# == 3 )) || { echo 'PG18_UPGRADE_BLOCKED=INVALID_ARGUMENT_COUNT'; exit 2; }
sha="$1"
container="$2"
socket="$3"
[[ "$sha" =~ ^[0-9a-f]{40}$ ]] || { echo 'PG18_UPGRADE_BLOCKED=INVALID_SOURCE_SHA'; exit 2; }
[[ "$GITHUB_ACTIONS" == true && -n "$RUNNER_TEMP" ]] || {
  echo 'PG18_UPGRADE_BLOCKED=CI_ONLY'; exit 2;
}
[[ "$(id -u)" != 0 ]] || { echo 'PG18_UPGRADE_BLOCKED=NO_ROOT'; exit 2; }
[[ "$container" == kmj-pg18-laravel-ci ]] || {
  echo 'PG18_UPGRADE_BLOCKED=UNEXPECTED_CONTAINER'; exit 2;
}
# The socket must be a real AF_UNIX socket under this runner's private QA dir.
[[ "$socket" == "$RUNNER_TEMP"/kmj-pg18-qa.*/socket && -d "$socket" && ! -L "$socket" &&
   -S "$socket/.s.PGSQL.5432" ]] || { echo 'PG18_UPGRADE_BLOCKED=UNTRUSTED_SOCKET'; exit 2; }
[[ "$DB_CONNECTION" == pgsql && "$DB_DATABASE" == kmj_release_qa &&
   "$DB_HOST" == "$socket" && "$DB_URL" == "" ]] || {
  echo 'PG18_UPGRADE_BLOCKED=DATABASE_IDENTITY'; exit 2;
}
[[ "$(git rev-parse HEAD)" == "$sha" ]] || { echo 'PG18_UPGRADE_BLOCKED=SHA_DRIFT'; exit 2; }
[[ "$(basename "$(git rev-parse --show-toplevel)")" == kmj-main-platform ]] || {
  echo 'PG18_UPGRADE_BLOCKED=REPOSITORY'; exit 2;
}
[[ "$(docker inspect --format '{{.State.Running}}' "$container")" == true &&
   "$(docker inspect --format '{{.HostConfig.NetworkMode}}' "$container")" == none ]] || {
  echo 'PG18_UPGRADE_BLOCKED=NETWORK_OR_CONTAINER'; exit 2;
}
pgver="$(docker exec -u postgres "$container" psql -h /var/run/postgresql -X -qAt \
  -v ON_ERROR_STOP=1 -U kmj_qa -d kmj_release_qa -c 'SHOW server_version_num')"
[[ "$pgver" =~ ^[0-9]+$ ]] && (( pgver / 10000 == 18 )) || {
  echo 'PG18_UPGRADE_BLOCKED=POSTGRES_VERSION'; exit 2;
}

# A fixed, second database in the disposable container, never the main QA DB.
docker exec -u postgres "$container" createdb -h /var/run/postgresql \
  -U kmj_qa kmj_upgrade_qa >/dev/null
query() {
  docker exec -u postgres "$container" psql -h /var/run/postgresql -X -qAt \
    -v ON_ERROR_STOP=1 -U kmj_qa -d kmj_upgrade_qa -c "$1"
}
[[ "$(query "SELECT count(*) FROM pg_catalog.pg_tables WHERE schemaname='public'")" == 0 ]] || {
  echo 'PG18_UPGRADE_BLOCKED=NONEMPTY_BASE'; exit 2;
}
export DB_DATABASE=kmj_upgrade_qa

# Laravel --step records independent batches. The twelve newer migrations must
# be independently exercised and removed before restoring the exact historic slice.
# Never quietly advance the historical cutoff or weaken its exact list.
php artisan migrate --step --force --no-interaction --no-ansi >/dev/null
new_migration='2026_12_08_090100_create_omnidesk_relay_settings_table'
webhook_migration='2026_12_08_130000_add_verifier_revision_to_payment_webhook_events'
new_latest="$(query "SELECT migration FROM migrations ORDER BY batch DESC, id DESC LIMIT 1")"
new_count="$(query "SELECT count(*) FROM migrations
  WHERE migration > '2026_12_06_203000_add_kmj_mail_attachment_manifest'")"
term_migration='2026_12_09_120000_create_cloudos_paid_order_terms'
quota_migration='2026_12_10_090000_add_modelfabric_hourly_monthly_caps'
kslp_migration='2026_12_18_140000_add_encrypted_private_key_and_product_plans'
sales_migration='2026_12_20_161500_create_sales_enquiries_table'
desktop_link_migration='2026_12_22_090000_create_omnidesk_desktop_link_grants'
staff_migration='2026_12_29_180000_create_platform_staff_directory'
support_migration='2026_12_29_181000_create_platform_support_cases'
workforce_migration='2026_12_29_190200_create_platform_staff_workforce_records'
payroll_migration='2026_12_29_190400_create_platform_staff_pay_statements'
conversion_migration='2026_12_30_103000_create_sales_conversion_records_table'
[[ "$new_latest" == "$conversion_migration" && "$new_count" == 12 &&
   "$(query "SELECT count(*) FROM migrations WHERE migration IN ('$new_migration','$webhook_migration','$term_migration','$quota_migration','$kslp_migration','$sales_migration','$desktop_link_migration','$staff_migration','$support_migration','$workforce_migration','$payroll_migration','$conversion_migration')")" == 12 ]] || {
  echo 'PG18_UPGRADE_BLOCKED=UNREVIEWED_NEW_MIGRATION'; exit 2;
}
check_desktop_link_schema() {
  [[ "$(query "SELECT count(*) FROM omnidesk_desktop_link_grants")" == 0 &&
     "$(query "SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND table_name='omnidesk_desktop_link_grants' AND column_name IN ('code_sha256','state_sha256','user_id','organization_id','license_id','code_challenge','device_public_key','device_fingerprint','installation_id','expires_at','created_at') AND is_nullable='NO'")" == 11 &&
     "$(query "SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND table_name='omnidesk_desktop_link_grants' AND column_name='consumed_at' AND is_nullable='YES'")" == 1 &&
     "$(query "SELECT count(*) FROM information_schema.table_constraints c JOIN information_schema.key_column_usage k USING (constraint_catalog,constraint_schema,constraint_name,table_catalog,table_schema,table_name) WHERE c.table_schema='public' AND c.table_name='omnidesk_desktop_link_grants' AND ((c.constraint_type='PRIMARY KEY' AND k.column_name='code_sha256') OR (c.constraint_type='UNIQUE' AND k.column_name='state_sha256'))")" == 2 &&
     "$(query "SELECT count(*) FROM migrations WHERE migration='$desktop_link_migration'")" == 1 ]] || {
    echo 'PG18_DESKTOP_LINK_SCHEMA=FAIL'; exit 1;
  }
}
check_desktop_link_removed() {
  [[ "$(query "SELECT (to_regclass('public.omnidesk_desktop_link_grants') IS NULL AND NOT EXISTS (SELECT 1 FROM migrations WHERE migration='$desktop_link_migration'))::int")" == 1 ]] || {
    echo 'PG18_DESKTOP_LINK_ROLLBACK=FAIL'; exit 1;
  }
}
check_staff_schema() {
  [[ "$(query "SELECT (NOT EXISTS (SELECT 1 FROM platform_staff_members)
    AND NOT EXISTS (SELECT 1 FROM platform_staff_events)
    AND EXISTS (SELECT 1 FROM migrations WHERE migration='$staff_migration')
    AND (SELECT count(*) FROM pg_constraint WHERE conrelid IN ('public.platform_staff_members'::regclass,'public.platform_staff_events'::regclass)
      AND contype='f' AND confrelid='public.users'::regclass AND confdeltype='r')=3
    AND EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid='public.platform_staff_events'::regclass
      AND contype='u' AND pg_get_constraintdef(oid)='UNIQUE (user_id, revision)'))::int")" == 1 ]] || {
    echo 'PG18_STAFF_SCHEMA=FAIL'; exit 1;
  }
}
check_staff_removed() {
  [[ "$(query "SELECT (to_regclass('public.platform_staff_members') IS NULL
    AND to_regclass('public.platform_staff_events') IS NULL
    AND NOT EXISTS (SELECT 1 FROM migrations WHERE migration='$staff_migration'))::int")" == 1 ]] || {
    echo 'PG18_STAFF_ROLLBACK=FAIL'; exit 1;
  }
}
check_workforce_schema() {
  [[ "$(query "SELECT (NOT EXISTS (SELECT 1 FROM platform_staff_attendance)
    AND NOT EXISTS (SELECT 1 FROM platform_staff_leave_requests)
    AND NOT EXISTS (SELECT 1 FROM platform_staff_leave_events)
    AND (SELECT count(*) FROM migrations WHERE migration='$workforce_migration')=1
    AND (SELECT count(*) FROM pg_constraint WHERE contype='f' AND confdeltype='r' AND
      ((conrelid IN ('public.platform_staff_attendance'::regclass,'public.platform_staff_leave_requests'::regclass)
        AND confrelid='public.platform_staff_members'::regclass)
       OR (conrelid='public.platform_staff_leave_events'::regclass
        AND confrelid IN ('public.platform_staff_leave_requests'::regclass,'public.users'::regclass))))=4
    AND EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid='public.platform_staff_attendance'::regclass
      AND contype='u' AND pg_get_constraintdef(oid)='UNIQUE (staff_user_id, work_date)')
    AND EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid='public.platform_staff_leave_events'::regclass
      AND contype='u' AND pg_get_constraintdef(oid)='UNIQUE (leave_request_id, revision)')
    AND (SELECT count(*) FROM information_schema.columns WHERE table_schema='public'
      AND table_name='platform_staff_attendance' AND column_name='checked_out_at' AND is_nullable='YES')=1)::int")" == 1 ]] || {
    echo 'PG18_WORKFORCE_SCHEMA=FAIL'; exit 1;
  }
}
check_workforce_removed() {
  [[ "$(query "SELECT (to_regclass('public.platform_staff_attendance') IS NULL
    AND to_regclass('public.platform_staff_leave_requests') IS NULL
    AND to_regclass('public.platform_staff_leave_events') IS NULL
    AND NOT EXISTS (SELECT 1 FROM migrations WHERE migration='$workforce_migration'))::int")" == 1 ]] || {
    echo 'PG18_WORKFORCE_ROLLBACK=FAIL'; exit 1;
  }
}
check_payroll_schema() {
  [[ "$(query "SELECT (NOT EXISTS (SELECT 1 FROM platform_staff_pay_statements)
    AND (SELECT count(*) FROM migrations WHERE migration='$payroll_migration')=1
    AND (SELECT count(*) FROM pg_constraint WHERE contype='f' AND confdeltype='r'
      AND conrelid='public.platform_staff_pay_statements'::regclass
      AND confrelid='public.platform_staff_members'::regclass)=1
    AND (SELECT count(*) FROM pg_constraint WHERE contype='f' AND confdeltype='r'
      AND conrelid='public.platform_staff_pay_statements'::regclass
      AND confrelid='public.users'::regclass)=2
    AND EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid='public.platform_staff_pay_statements'::regclass
      AND contype='u' AND pg_get_constraintdef(oid)='UNIQUE (staff_user_id, period)')
    AND (SELECT count(*) FROM information_schema.columns WHERE table_schema='public'
      AND table_name='platform_staff_pay_statements' AND column_name IN ('published_at','published_by')
      AND is_nullable='YES')=2
    AND (SELECT count(*) FROM information_schema.columns WHERE table_schema='public'
      AND table_name='platform_staff_pay_statements' AND column_name IN ('staff_user_id','period','gross_minor','deduction_minor','status','revision','created_by')
      AND is_nullable='NO')=7)::int")" == 1 ]] || {
    echo 'PG18_PAYROLL_SCHEMA=FAIL'; exit 1;
  }
}
check_payroll_removed() {
  [[ "$(query "SELECT (to_regclass('public.platform_staff_pay_statements') IS NULL
    AND NOT EXISTS (SELECT 1 FROM migrations WHERE migration='$payroll_migration'))::int")" == 1 ]] || {
    echo 'PG18_PAYROLL_ROLLBACK=FAIL'; exit 1;
  }
}
check_conversion_schema() {
  [[ "$(query "SELECT (NOT EXISTS (SELECT 1 FROM sales_conversion_records)
    AND (SELECT count(*) FROM migrations WHERE migration='$conversion_migration')=1
    AND (SELECT count(*) FROM information_schema.columns WHERE table_schema='public'
      AND table_name='sales_conversion_records' AND column_name IN ('enquiry_id','order_id','organization_id','product_id','buyer_user_id','enquiry_revision','approved_quote_sequence','accepted_quote_sequence','confirmation_sequence','invoice_reference','currency','total_minor','recorded_by_user_id','created_at') AND is_nullable='NO')=14
    AND EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid='public.sales_conversion_records'::regclass
      AND contype='p' AND pg_get_constraintdef(oid)='PRIMARY KEY (enquiry_id)')
    AND (SELECT count(*) FROM pg_constraint WHERE conrelid='public.sales_conversion_records'::regclass
      AND contype='u' AND pg_get_constraintdef(oid) IN ('UNIQUE (order_id)','UNIQUE (invoice_reference)'))=2
    AND (SELECT count(*) FROM pg_constraint WHERE conrelid='public.sales_conversion_records'::regclass
      AND contype='f' AND confdeltype='r' AND confrelid IN ('public.sales_enquiries'::regclass,'public.commerce_orders'::regclass))=2)::int")" == 1 ]] || {
    echo 'PG18_CONVERSION_SCHEMA=FAIL'; exit 1;
  }
}
check_conversion_removed() {
  [[ "$(query "SELECT (to_regclass('public.sales_conversion_records') IS NULL
    AND NOT EXISTS (SELECT 1 FROM migrations WHERE migration='$conversion_migration'))::int")" == 1 ]] || {
    echo 'PG18_CONVERSION_ROLLBACK=FAIL'; exit 1;
  }
}
check_conversion_schema
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
check_conversion_removed
[[ "$(query "SELECT migration FROM migrations ORDER BY batch DESC, id DESC LIMIT 1")" == "$payroll_migration" ]] || {
  echo 'PG18_CONVERSION_PREDECESSOR=FAIL'; exit 1;
}
echo 'PG18_CONVERSION_INITIAL_ROLLBACK=PASS'
check_payroll_schema
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
check_payroll_removed
[[ "$(query "SELECT migration FROM migrations ORDER BY batch DESC, id DESC LIMIT 1")" == "$workforce_migration" ]] || {
  echo 'PG18_PAYROLL_PREDECESSOR=FAIL'; exit 1;
}
echo 'PG18_PAYROLL_INITIAL_ROLLBACK=PASS'
check_workforce_schema
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
check_workforce_removed
[[ "$(query "SELECT migration FROM migrations ORDER BY batch DESC, id DESC LIMIT 1")" == "$support_migration" ]] || {
  echo 'PG18_WORKFORCE_PREDECESSOR=FAIL'; exit 1;
}
echo 'PG18_WORKFORCE_INITIAL_ROLLBACK=PASS'
check_support_schema() {
  [[ "$(query "SELECT (NOT EXISTS (SELECT 1 FROM platform_support_cases)
    AND NOT EXISTS (SELECT 1 FROM platform_support_case_events)
    AND (SELECT count(*) FROM migrations WHERE migration='$support_migration')=1
    AND (SELECT count(*) FROM pg_constraint WHERE contype='f'
      AND conrelid IN ('public.platform_support_cases'::regclass,'public.platform_support_case_events'::regclass))=7
    AND (SELECT count(*) FROM pg_constraint c JOIN pg_attribute a
      ON a.attrelid=c.conrelid AND c.conkey=ARRAY[a.attnum]
      JOIN pg_attribute f ON f.attrelid=c.confrelid AND c.confkey=ARRAY[f.attnum]
      WHERE c.contype='f' AND c.confdeltype='r' AND f.attname='id'
      AND ((c.conrelid='public.platform_support_cases'::regclass
        AND ((a.attname='organization_id' AND c.confrelid='public.organizations'::regclass)
          OR (a.attname='order_id' AND c.confrelid='public.commerce_orders'::regclass)
          OR (a.attname IN ('requester_user_id','assignee_user_id') AND c.confrelid='public.users'::regclass)))
        OR (c.conrelid='public.platform_support_case_events'::regclass
        AND ((a.attname='case_id' AND c.confrelid='public.platform_support_cases'::regclass)
          OR (a.attname IN ('actor_id','assignee_user_id') AND c.confrelid='public.users'::regclass)))))=7
    AND EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid='public.platform_support_case_events'::regclass
      AND contype='u' AND pg_get_constraintdef(oid)='UNIQUE (case_id, revision)')
    AND (SELECT count(*) FROM information_schema.columns WHERE table_schema='public'
      AND table_name='platform_support_cases' AND column_name IN ('id','organization_id','order_id','requester_user_id','encrypted_summary','status','revision') AND is_nullable='NO')=7
    AND (SELECT count(*) FROM information_schema.columns WHERE table_schema='public'
      AND table_name='platform_support_cases' AND column_name IN ('assignee_user_id','assignee_revision') AND is_nullable='YES')=2
    AND (SELECT count(*) FROM information_schema.columns WHERE table_schema='public'
      AND table_name='platform_support_case_events' AND column_name IN ('case_id','actor_id','action','to_status','revision','created_at') AND is_nullable='NO')=6)::int")" == 1 ]] || {
    echo 'PG18_SUPPORT_SCHEMA=FAIL'; exit 1;
  }
}
check_support_removed() {
  [[ "$(query "SELECT (to_regclass('public.platform_support_cases') IS NULL
    AND to_regclass('public.platform_support_case_events') IS NULL
    AND NOT EXISTS (SELECT 1 FROM migrations WHERE migration='$support_migration'))::int")" == 1 ]] || {
    echo 'PG18_SUPPORT_ROLLBACK=FAIL'; exit 1;
  }
}
check_support_schema
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
check_support_removed
[[ "$(query "SELECT migration FROM migrations ORDER BY batch DESC, id DESC LIMIT 1")" == "$staff_migration" ]] || {
  echo 'PG18_SUPPORT_PREDECESSOR=FAIL'; exit 1;
}
echo 'PG18_SUPPORT_INITIAL_ROLLBACK=PASS'
check_staff_schema
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
check_staff_removed
[[ "$(query "SELECT migration FROM migrations ORDER BY batch DESC, id DESC LIMIT 1")" == "$desktop_link_migration" ]] || {
  echo 'PG18_STAFF_PREDECESSOR=FAIL'; exit 1;
}
check_desktop_link_schema
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
check_desktop_link_removed
[[ "$(query "SELECT migration FROM migrations ORDER BY batch DESC, id DESC LIMIT 1")" == "$sales_migration" ]] || {
  echo 'PG18_DESKTOP_LINK_PREDECESSOR=FAIL'; exit 1;
}
echo 'PG18_DESKTOP_LINK_INITIAL_ROLLBACK=PASS'
check_sales_schema() {
  [[ "$(query "SELECT count(*) FROM sales_enquiries")" == 0 &&
     "$(query "SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND table_name='sales_enquiries' AND column_name IN ('id','product','intent','source','timeline','brief','stage','revision') AND is_nullable='NO'")" == 8 &&
     "$(query "SELECT count(*) FROM migrations WHERE migration='$sales_migration'")" == 1 ]] || {
    echo 'PG18_SALES_SCHEMA=FAIL'; exit 1;
  }
}
check_sales_removed() {
  [[ "$(query "SELECT (to_regclass('public.sales_enquiries') IS NULL AND NOT EXISTS (SELECT 1 FROM migrations WHERE migration='$sales_migration'))::int")" == 1 ]] || {
    echo 'PG18_SALES_ROLLBACK=FAIL'; exit 1;
  }
}
check_sales_schema
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
check_sales_removed
[[ "$(query "SELECT migration FROM migrations ORDER BY batch DESC, id DESC LIMIT 1")" == "$kslp_migration" ]] || {
  echo 'PG18_SALES_PREDECESSOR=FAIL'; exit 1;
}
echo 'PG18_SALES_INITIAL_ROLLBACK=PASS'
[[ "$(query "SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND table_name='kslp_signing_keys' AND column_name='encrypted_private_key' AND is_nullable='YES'")" == 1 &&
   "$(query "SELECT count(*) FROM kslp_product_plans")" == 0 ]] || {
  echo 'PG18_KSLP_MANAGED_KEYS_SCHEMA=FAIL'; exit 1;
}
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
[[ "$(query "SELECT (to_regclass('public.kslp_product_plans') IS NULL AND NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema='public' AND table_name='kslp_signing_keys' AND column_name='encrypted_private_key') AND NOT EXISTS (SELECT 1 FROM migrations WHERE migration='$kslp_migration'))::int")" == 1 ]] || {
  echo 'PG18_KSLP_MANAGED_KEYS_INITIAL_ROLLBACK=FAIL'; exit 1;
}
echo 'PG18_KSLP_MANAGED_KEYS_INITIAL_ROLLBACK=PASS'
[[ "$(query "SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND table_name='ai_providers' AND column_name IN ('hourly_request_cap','monthly_request_cap') AND is_nullable='YES'")" == 2 ]] || {
  echo 'PG18_QUOTA_SCHEMA=FAIL'; exit 1;
}
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
[[ "$(query "SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND table_name='ai_providers' AND column_name IN ('hourly_request_cap','monthly_request_cap')")" == 0 &&
   "$(query "SELECT count(*) FROM migrations WHERE migration='$quota_migration'")" == 0 ]] || {
  echo 'PG18_QUOTA_INITIAL_ROLLBACK=FAIL'; exit 1;
}
# The new term table must start empty, with an exact order primary key.
[[ "$(query "SELECT count(*) FROM cloudos_paid_order_terms")" == 0 &&
   "$(query "SELECT count(*) FROM information_schema.table_constraints WHERE table_schema='public' AND table_name='cloudos_paid_order_terms' AND constraint_type='PRIMARY KEY'")" == 1 &&
   "$(query "SELECT count(*) FROM information_schema.table_constraints WHERE table_schema='public' AND table_name='cloudos_paid_order_terms' AND constraint_type='FOREIGN KEY'")" == 6 &&
   "$(query "SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND table_name='kslp_licenses' AND column_name='commercial_order_id' AND is_nullable='YES'")" == 1 ]] || {
  echo 'PG18_PAID_TERM_SCHEMA=FAIL'; exit 1;
}
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
[[ "$(query "SELECT (to_regclass('public.cloudos_paid_order_terms') IS NULL AND NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema='public' AND table_name='kslp_licenses' AND column_name='commercial_order_id') AND NOT EXISTS (SELECT 1 FROM migrations WHERE migration='$term_migration'))::int")" == 1 ]] || {
  echo 'PG18_PAID_TERM_INITIAL_ROLLBACK=FAIL'; exit 1;
}
echo 'PG18_PAID_TERM_INITIAL_ROLLBACK=PASS'
# Preserve a synthetic historical webhook receipt through rollback/reapply.
[[ "$(query "SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND table_name='payment_webhook_events' AND column_name='verifier_revision' AND is_nullable='YES'")" == 1 ]] || {
  echo 'PG18_WEBHOOK_REVISION_SCHEMA=FAIL'; exit 1;
}
query "INSERT INTO payment_webhook_events (provider,event_id,event_type,payload_sha256,processing_status,received_at,created_at,updated_at)
 VALUES ('razorpay','evt_pg18_revision_fixture','payment.captured',repeat('a',64),'received',NOW(),NOW(),NOW())" >/dev/null
webhook_fixture="SELECT count(*) FROM payment_webhook_events WHERE provider='razorpay' AND event_id='evt_pg18_revision_fixture' AND payload_sha256=repeat('a',64) AND processing_status='received'"
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
[[ "$(query "$webhook_fixture")" == 1 &&
   "$(query "SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND table_name='payment_webhook_events' AND column_name='verifier_revision'")" == 0 &&
   "$(query "SELECT count(*) FROM migrations WHERE migration='$webhook_migration'")" == 0 ]] || {
  echo 'PG18_WEBHOOK_REVISION_ROLLBACK=FAIL'; exit 1;
}
echo 'PG18_WEBHOOK_REVISION_ROLLBACK_PRESERVED_RECEIPT=PASS'
[[ "$(query "SELECT count(*) FROM omnidesk_relay_settings")" == 0 ]] || {
  echo 'PG18_UPGRADE_BLOCKED=OMNIDESK_RELAY_NONEMPTY'; exit 2;
}
echo 'PG18_OMNIDESK_NEW_SCHEMA_EMPTY=PASS'
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
[[ "$(query "SELECT (to_regclass('public.omnidesk_relay_settings') IS NULL AND
 NOT EXISTS (SELECT 1 FROM migrations WHERE migration='$new_migration'))::int")" == 1 ]] || {
  echo 'PG18_UPGRADE_BLOCKED=OMNIDESK_ROLLBACK'; exit 2;
}
echo 'PG18_OMNIDESK_NEW_MIGRATION_ROLLBACK=PASS'
latest="$(query "SELECT string_agg(migration, ',' ORDER BY batch DESC, id DESC)
  FROM (SELECT migration, batch, id FROM migrations ORDER BY batch DESC, id DESC LIMIT 10) recent")"
expected="2026_12_06_203000_add_kmj_mail_attachment_manifest,2026_12_06_201500_add_native_dispatch_fence_to_ai_model_device_consents,2026_12_06_200000_create_kmj_mail_draft_attachments,2026_12_06_193000_create_ai_model_device_token_bindings,2026_12_06_190000_add_external_mail_recipient_extras,2026_11_29_180000_create_ai_model_device_consents,2026_11_28_000100_create_website_settings_table,2026_11_27_150000_create_product_signups_table,2026_11_27_120000_create_oauth_identities_table,2026_11_27_000100_create_ai_shared_quota_reservations_table"
[[ "$latest" == "$expected" ]] || {
  echo 'PG18_UPGRADE_BLOCKED=HISTORICAL_CUTOFF_DRIFT'; exit 2;
}
php artisan migrate:rollback --step=10 --force --no-interaction --no-ansi >/dev/null
new_tables="to_regclass('public.ai_model_device_consents'),
 to_regclass('public.website_settings'),
 to_regclass('public.product_signups'),
 to_regclass('public.oauth_identities'),
 to_regclass('public.ai_shared_quota_reservations')"
[[ "$(query "SELECT (to_regclass('public.ai_model_device_token_bindings') IS NULL AND
 to_regclass('public.ai_model_device_consents') IS NULL AND
 to_regclass('public.website_settings') IS NULL AND
 to_regclass('public.product_signups') IS NULL AND
 to_regclass('public.oauth_identities') IS NULL AND
 to_regclass('public.ai_shared_quota_reservations') IS NULL AND
 to_regclass('public.kmj_mail_draft_attachments') IS NULL AND
 NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema='public' AND table_name='kmj_mail_messages' AND column_name IN ('external_recipient_extras','attachment_manifest_sha256')))::int")" == 1 ]] || {
  echo 'PG18_UPGRADE_BLOCKED=INCORRECT_OLD_SCHEMA'; exit 2;
}
# Only synthetic, nonpersonal tenant/product/issuer/license fixture data.
query "INSERT INTO organizations (id,name,created_at,updated_at) VALUES
 ('10000000-0000-4000-8000-000000000001','Synthetic prior tenant A',NOW(),NOW()),
 ('20000000-0000-4000-8000-000000000002','Synthetic prior tenant B',NOW(),NOW());
 INSERT INTO kslp_issuer_subscriptions
 (id,organization_id,tier,status,product_limit,monthly_issue_limit,created_at,updated_at)
 VALUES
 ('30000000-0000-4000-8000-000000000003','10000000-0000-4000-8000-000000000001','professional','active',2,10,NOW(),NOW()),
 ('40000000-0000-4000-8000-000000000004','20000000-0000-4000-8000-000000000002','business','active',2,10,NOW(),NOW());
 INSERT INTO kslp_licensed_products (id,organization_id,product_code,name,status,created_at,updated_at)
 VALUES
 ('50000000-0000-4000-8000-000000000005','10000000-0000-4000-8000-000000000001','VENDOR.PREUPGRADE.A','Synthetic alpha','active',NOW(),NOW()),
 ('60000000-0000-4000-8000-000000000006','20000000-0000-4000-8000-000000000002','VENDOR.PREUPGRADE.B','Synthetic beta','active',NOW(),NOW());
 INSERT INTO kslp_licenses (id,customer_id,product,plan,status,issuer_organization_id,starts_at,expires_at,created_at,updated_at)
 VALUES
 ('70000000-0000-4000-8000-000000000007','qa-synthetic-a','VENDOR.PREUPGRADE.A','trial','active','10000000-0000-4000-8000-000000000001',NOW(),NOW()+INTERVAL '30 days',NOW(),NOW()),
 ('80000000-0000-4000-8000-000000000008','qa-synthetic-b','VENDOR.PREUPGRADE.B','trial','active','20000000-0000-4000-8000-000000000002',NOW(),NOW()+INTERVAL '30 days',NOW(),NOW());" >/dev/null
# A synthetic legacy mail draft must survive both directions with its body,
# primary recipient and private mailbox owner unchanged.
query "WITH actor AS (
 INSERT INTO users (name,email,password,created_at,updated_at)
 VALUES ('Synthetic mail owner','mail-upgrade@example.invalid','not-a-login-hash',NOW(),NOW())
 RETURNING id
 )
 INSERT INTO kmj_mail_messages
 (mailbox_user_id,sender_user_id,thread_id,folder,subject,body,recipient_email,created_at,updated_at)
 SELECT id,id,'90000000-0000-4000-8000-000000000009','drafts','Synthetic legacy draft','Synthetic body','receiver@example.invalid',NOW(),NOW() FROM actor;" >/dev/null
mail_fingerprint="SELECT md5(string_agg(m.mailbox_user_id::text || ':' || m.sender_user_id::text ||
 ':' || m.thread_id::text || ':' || m.folder || ':' || m.subject || ':' || m.body ||
 ':' || m.recipient_email, '|' ORDER BY m.id))
 FROM kmj_mail_messages m JOIN users u ON u.id=m.mailbox_user_id
 WHERE u.email='mail-upgrade@example.invalid'"
mail_before="$(query "$mail_fingerprint")"
[[ "$mail_before" =~ ^[a-f0-9]{32}$ ]] || {
  echo 'PG18_UPGRADE_BLOCKED=NO_MAIL_FIXTURE'; exit 2;
}
fingerprint="SELECT md5(string_agg(
 o.id::text || ':' || p.product_code || ':' || l.id::text,
 '|' ORDER BY o.id, p.product_code, l.id))
 FROM organizations o
 JOIN kslp_licensed_products p ON p.organization_id=o.id
 JOIN kslp_licenses l ON l.issuer_organization_id=o.id AND l.product=p.product_code
 WHERE o.id IN ('10000000-0000-4000-8000-000000000001',
                '20000000-0000-4000-8000-000000000002')"
before="$(query "$fingerprint")"
[[ "$before" =~ ^[a-f0-9]{32}$ ]] || {
  echo 'PG18_UPGRADE_BLOCKED=NO_FIXTURE'; exit 2;
}
[[ "$(query "SELECT (count(*)=2 AND count(DISTINCT organization_id)=2)::int
FROM kslp_licensed_products WHERE product_code LIKE 'VENDOR.PREUPGRADE.%'")" == 1 ]] || {
  echo 'PG18_UPGRADE_BLOCKED=TENANT_FIXTURES'; exit 2;
}
echo 'PG18_OLD_SCHEMA_POPULATED_TWO_TENANTS=PASS'
# Synthetic provider with an existing owner daily cap; no usable credential or network request.
query "INSERT INTO ai_providers (id,organization_id,name,preset,base_url,api_key,enabled,free_only,priority,daily_request_cap,created_at,updated_at)
 VALUES ('a0000000-0000-4000-8000-000000000010','10000000-0000-4000-8000-000000000001','Synthetic quota fixture','groq','https://api.groq.com/openai/v1','not-a-credential',false,true,17,73,NOW(),NOW())" >/dev/null
quota_fixture="SELECT count(*) FROM ai_providers WHERE id='a0000000-0000-4000-8000-000000000010' AND organization_id='10000000-0000-4000-8000-000000000001' AND daily_request_cap=73 AND priority=17 AND enabled=false"

# Apply all ten historic and twelve explicitly enumerated additions to the synthetic database.
# Verify empty support, staff, desktop-link and sales tables and existing tenant, mail and licensing fixtures.
php artisan migrate --force --no-interaction --no-ansi >/dev/null
check_conversion_schema
echo 'PG18_CONVERSION_POPULATED_UPGRADE=PASS'
check_payroll_schema
echo 'PG18_PAYROLL_POPULATED_UPGRADE=PASS'
check_workforce_schema
echo 'PG18_WORKFORCE_POPULATED_UPGRADE=PASS'
check_support_schema
echo 'PG18_SUPPORT_POPULATED_UPGRADE=PASS'
check_staff_schema
echo 'PG18_STAFF_POPULATED_UPGRADE=PASS'
check_desktop_link_schema
echo 'PG18_DESKTOP_LINK_POPULATED_UPGRADE=PASS'
check_sales_schema
echo 'PG18_SALES_POPULATED_UPGRADE=PASS'
[[ "$(query "SELECT count(*) FROM kslp_product_plans")" == 0 &&
   "$(query "SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND table_name='kslp_signing_keys' AND column_name='encrypted_private_key' AND is_nullable='YES'")" == 1 ]] || {
  echo 'PG18_UPGRADE_KSLP_MANAGED_KEYS=FAIL'; exit 1;
}
echo 'PG18_UPGRADE_KSLP_MANAGED_KEYS_EMPTY=PASS'
[[ "$(query "SELECT count(*) FROM omnidesk_relay_settings")" == 0 ]] || {
  echo 'PG18_UPGRADE_OMNIDESK_RELAY_NONEMPTY=FAIL'; exit 1;
}
echo 'PG18_UPGRADE_OMNIDESK_RELAY_EMPTY=PASS'
[[ "$(query "SELECT count(*) FROM cloudos_paid_order_terms")" == 0 &&
   "$(query "SELECT count(*) FROM kslp_licenses WHERE commercial_order_id IS NOT NULL")" == 0 ]] || {
  echo 'PG18_UPGRADE_PAID_TERM_UNEXPECTED_ROWS=FAIL'; exit 1;
}
echo 'PG18_UPGRADE_PAID_TERM_EMPTY=PASS'
[[ "$(query "$webhook_fixture")" == 1 &&
   "$(query "SELECT count(*) FROM payment_webhook_events WHERE event_id='evt_pg18_revision_fixture' AND verifier_revision IS NULL")" == 1 ]] || {
  echo 'PG18_WEBHOOK_REVISION_LEGACY_PROOF=FAIL'; exit 1;
}
echo 'PG18_WEBHOOK_REVISION_LEGACY_RECEIPT_UNVERIFIED=PASS'
[[ "$(query "$quota_fixture")" == 1 &&
   "$(query "SELECT count(*) FROM ai_providers WHERE id='a0000000-0000-4000-8000-000000000010' AND hourly_request_cap IS NULL AND monthly_request_cap IS NULL")" == 1 ]] || {
  echo 'PG18_QUOTA_UPGRADE_PRESERVATION=FAIL'; exit 1;
}
query "UPDATE ai_providers SET hourly_request_cap=5,monthly_request_cap=100 WHERE id='a0000000-0000-4000-8000-000000000010'" >/dev/null
[[ "$(query "SELECT count(*) FROM ai_providers WHERE id='a0000000-0000-4000-8000-000000000010' AND hourly_request_cap=5 AND monthly_request_cap=100 AND daily_request_cap=73")" == 1 ]] || {
  echo 'PG18_QUOTA_CAP_WRITE=FAIL'; exit 1;
}
echo 'PG18_QUOTA_UPGRADE_PRESERVED_DAILY_CAP=PASS'
[[ "$(query "SELECT (to_regclass('public.ai_model_device_token_bindings') IS NOT NULL AND
 to_regclass('public.ai_model_device_consents') IS NOT NULL AND
 to_regclass('public.website_settings') IS NOT NULL AND
 to_regclass('public.product_signups') IS NOT NULL AND
 to_regclass('public.oauth_identities') IS NOT NULL AND
 to_regclass('public.ai_shared_quota_reservations') IS NOT NULL AND
 to_regclass('public.kmj_mail_draft_attachments') IS NOT NULL AND
 EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema='public' AND table_name='kmj_mail_messages' AND column_name='external_recipient_extras' AND is_nullable='YES') AND
 EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema='public' AND table_name='kmj_mail_messages' AND column_name='attachment_manifest_sha256' AND is_nullable='YES'))::int")" == 1 ]] || {
  echo 'PG18_UPGRADE_SCHEMA=FAIL'; exit 1;
}
[[ "$(query "$fingerprint")" == "$before" ]] || {
  echo 'PG18_UPGRADE_PRESERVED_LICENSE_TENANTS=FAIL'; exit 1;
}
echo 'PG18_UPGRADE_PRESERVED_LICENSE_TENANTS=PASS'
[[ "$(query "SELECT count(*) FROM ai_model_device_token_bindings")" == 0 ]] || {
  echo 'PG18_UPGRADE_DEVICE_BINDINGS_NOT_EMPTY=FAIL'; exit 1;
}
echo 'PG18_UPGRADE_DEVICE_BINDINGS_EMPTY=PASS'
[[ "$(query "SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND table_name='ai_model_device_consents' AND column_name='native_dispatch_started_at'")" == 1 ]] || {
  echo 'PG18_UPGRADE_NATIVE_DISPATCH_FENCE=FAIL'; exit 1;
}
echo 'PG18_UPGRADE_NATIVE_DISPATCH_FENCE=PASS'
[[ "$(query "$mail_fingerprint")" == "$mail_before" &&
   "$(query "SELECT (count(*)=1 AND count(external_recipient_extras)=0)::int FROM kmj_mail_messages WHERE thread_id='90000000-0000-4000-8000-000000000009'")" == 1 ]] || {
  echo 'PG18_UPGRADE_PRESERVED_LEGACY_MAIL=FAIL'; exit 1;
}
echo 'PG18_UPGRADE_PRESERVED_LEGACY_MAIL=PASS'
[[ "$(query 'SELECT count(*) FROM kmj_mail_draft_attachments')" == 0 ]] || {
  echo 'PG18_UPGRADE_ATTACHMENT_TABLE_NOT_EMPTY=FAIL'; exit 1;
}
echo 'PG18_UPGRADE_PRIVATE_ATTACHMENT_TABLE_EMPTY=PASS'
[[ "$(query "SELECT (count(*)=1 AND count(attachment_manifest_sha256)=0)::int FROM kmj_mail_messages WHERE thread_id='90000000-0000-4000-8000-000000000009'")" == 1 ]] || {
  echo 'PG18_UPGRADE_LEGACY_ATTACHMENT_MANIFEST=FAIL'; exit 1;
}
echo 'PG18_UPGRADE_LEGACY_ATTACHMENT_MANIFEST=PASS'

# Independently revert the workforce migration with a synthetic prior staff
# membership. All twenty-two newly applied migrations remain covered: sales conversion,
# payroll and workforce independently, then the original nineteen, not merely the historic ten.
query "INSERT INTO platform_staff_members (user_id,department,status,revision,expires_at,created_at,updated_at)
 SELECT id,'Synthetic workforce QA','active',7,NOW()+INTERVAL '1 day',NOW(),NOW()
 FROM users WHERE email='mail-upgrade@example.invalid'" >/dev/null
staff_fixture="SELECT count(*) FROM platform_staff_members m JOIN users u ON u.id=m.user_id
 WHERE u.email='mail-upgrade@example.invalid' AND m.department='Synthetic workforce QA' AND m.status='active' AND m.revision=7"
[[ "$(query "$staff_fixture")" == 1 ]] || {
  echo 'PG18_WORKFORCE_STAFF_FIXTURE=FAIL'; exit 1;
}
# Rehearse the exact payroll predecessor with a populated workforce fixture.
query "INSERT INTO platform_staff_attendance (staff_user_id,work_date,checked_in_at,revision)
 SELECT id,DATE '2026-12-29',NOW(),1 FROM users WHERE email='mail-upgrade@example.invalid'" >/dev/null
attendance_fixture="SELECT count(*) FROM platform_staff_attendance a JOIN users u ON u.id=a.staff_user_id
 WHERE u.email='mail-upgrade@example.invalid' AND a.work_date=DATE '2026-12-29' AND a.revision=1"

# Prove that removing and reapplying the conversion record migration preserves its
# existing sales-enquiry parent and the already populated workforce records.
query "INSERT INTO sales_enquiries (id,product,intent,source,timeline,brief,stage,revision,created_at,updated_at)
 VALUES ('a0000000-0000-4000-8000-000000000011','synthetic-qa','quote','product','month','synthetic isolated fixture','proposal',7,NOW(),NOW())" >/dev/null
conversion_parent_fixture="SELECT count(*) FROM sales_enquiries WHERE id='a0000000-0000-4000-8000-000000000011' AND stage='proposal' AND revision=7"
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
check_conversion_removed
[[ "$(query "$conversion_parent_fixture")" == 1 && "$(query "$staff_fixture")" == 1 && "$(query "$attendance_fixture")" == 1 &&
   "$(query "SELECT migration FROM migrations ORDER BY batch DESC, id DESC LIMIT 1")" == "$payroll_migration" ]] || {
  echo 'PG18_CONVERSION_ROLLBACK_PRESERVE_PARENT=FAIL'; exit 1;
}
php artisan migrate --step --force --no-interaction --no-ansi >/dev/null
check_conversion_schema
[[ "$(query "$conversion_parent_fixture")" == 1 && "$(query "$staff_fixture")" == 1 && "$(query "$attendance_fixture")" == 1 ]] || {
  echo 'PG18_CONVERSION_REAPPLY_PRESERVE_PARENT=FAIL'; exit 1;
}
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
check_conversion_removed
[[ "$(query "$conversion_parent_fixture")" == 1 && "$(query "$staff_fixture")" == 1 && "$(query "$attendance_fixture")" == 1 ]] || {
  echo 'PG18_CONVERSION_ROLLBACK_PRESERVE_PARENT=FAIL'; exit 1;
}
echo 'PG18_CONVERSION_FINAL_ROLLBACK_PRESERVED_PARENT=PASS'
query "DELETE FROM sales_enquiries WHERE id='a0000000-0000-4000-8000-000000000011'" >/dev/null
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
check_payroll_removed
[[ "$(query "$staff_fixture")" == 1 && "$(query "$attendance_fixture")" == 1 &&
   "$(query "SELECT migration FROM migrations ORDER BY batch DESC, id DESC LIMIT 1")" == "$workforce_migration" ]] || {
  echo 'PG18_PAYROLL_ROLLBACK_PRESERVE_WORKFORCE=FAIL'; exit 1;
}
# Reapply only the payroll migration: the later conversion migration must stay
# absent so the next single-step rollback actually tests payroll.
php artisan migrate --path="database/migrations/${payroll_migration}.php" --step --force --no-interaction --no-ansi >/dev/null
check_payroll_schema
check_conversion_removed
[[ "$(query "$staff_fixture")" == 1 && "$(query "$attendance_fixture")" == 1 ]] || {
  echo 'PG18_PAYROLL_REAPPLY_PRESERVE_WORKFORCE=FAIL'; exit 1;
}
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
check_payroll_removed
[[ "$(query "$staff_fixture")" == 1 && "$(query "$attendance_fixture")" == 1 ]] || {
  echo 'PG18_PAYROLL_ROLLBACK_PRESERVE_WORKFORCE=FAIL'; exit 1;
}
echo 'PG18_PAYROLL_FINAL_ROLLBACK_PRESERVED_WORKFORCE=PASS'
# Delete only the synthetic attendance fixture before the workforce rollback.
query "DELETE FROM platform_staff_attendance WHERE staff_user_id=(SELECT id FROM users WHERE email='mail-upgrade@example.invalid')" >/dev/null
php artisan migrate:rollback --step=1 --force --no-interaction --no-ansi >/dev/null
check_workforce_removed
[[ "$(query "$staff_fixture")" == 1 &&
   "$(query "SELECT migration FROM migrations ORDER BY batch DESC, id DESC LIMIT 1")" == "$support_migration" ]] || {
  echo 'PG18_WORKFORCE_ROLLBACK_PRESERVE_STAFF=FAIL'; exit 1;
}
echo 'PG18_WORKFORCE_FINAL_ROLLBACK_PRESERVED_STAFF=PASS'
# Remove only our synthetic membership in the disposable QA database.
query "DELETE FROM platform_staff_members WHERE user_id=(SELECT id FROM users WHERE email='mail-upgrade@example.invalid')" >/dev/null
# Verify rollback removes the prior control-plane tables as well.
php artisan migrate:rollback --step=19 --force --no-interaction --no-ansi >/dev/null
check_support_removed
echo 'PG18_SUPPORT_FINAL_ROLLBACK=PASS'
check_staff_removed
echo 'PG18_STAFF_FINAL_ROLLBACK=PASS'
check_desktop_link_removed
echo 'PG18_DESKTOP_LINK_FINAL_ROLLBACK=PASS'
check_sales_removed
echo 'PG18_SALES_FINAL_ROLLBACK=PASS'
[[ "$(query "SELECT (to_regclass('public.cloudos_paid_order_terms') IS NULL AND NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema='public' AND table_name='kslp_licenses' AND column_name='commercial_order_id') AND NOT EXISTS (SELECT 1 FROM migrations WHERE migration='$term_migration'))::int")" == 1 ]] || {
  echo 'PG18_PAID_TERM_FINAL_ROLLBACK=FAIL'; exit 1;
}
echo 'PG18_PAID_TERM_FINAL_ROLLBACK=PASS'
[[ "$(query "SELECT (to_regclass('public.omnidesk_relay_settings') IS NULL AND
 NOT EXISTS (SELECT 1 FROM migrations WHERE migration='$new_migration'))::int")" == 1 ]] || {
  echo 'PG18_UPGRADE_OMNIDESK_ROLLBACK=FAIL'; exit 1;
}
echo 'PG18_UPGRADE_OMNIDESK_ROLLBACK=PASS'
[[ "$(query "$webhook_fixture")" == 1 &&
   "$(query "SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND table_name='payment_webhook_events' AND column_name='verifier_revision'")" == 0 ]] || {
  echo 'PG18_WEBHOOK_REVISION_FINAL_ROLLBACK=FAIL'; exit 1;
}
echo 'PG18_WEBHOOK_REVISION_FINAL_ROLLBACK_PRESERVED_RECEIPT=PASS'
[[ "$(query "$quota_fixture")" == 1 &&
   "$(query "SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND table_name='ai_providers' AND column_name IN ('hourly_request_cap','monthly_request_cap')")" == 0 &&
   "$(query "SELECT count(*) FROM migrations WHERE migration='$quota_migration'")" == 0 ]] || {
  echo 'PG18_QUOTA_FINAL_ROLLBACK=FAIL'; exit 1;
}
echo 'PG18_QUOTA_FINAL_ROLLBACK_PRESERVED_DAILY_CAP=PASS'
[[ "$(query "$fingerprint")" == "$before" ]] || {
  echo 'PG18_UPGRADE_ROLLBACK_PRESERVED_TENANTS=FAIL'; exit 1;
}
[[ "$(query "SELECT (to_regclass('public.ai_model_device_token_bindings') IS NULL AND
 to_regclass('public.ai_model_device_consents') IS NULL AND
 to_regclass('public.website_settings') IS NULL AND
 to_regclass('public.product_signups') IS NULL AND
 to_regclass('public.oauth_identities') IS NULL AND
 to_regclass('public.ai_shared_quota_reservations') IS NULL AND
 to_regclass('public.kmj_mail_draft_attachments') IS NULL AND
 to_regclass('public.kslp_product_plans') IS NULL AND
 NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema='public' AND table_name='kslp_signing_keys' AND column_name='encrypted_private_key') AND
 NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema='public' AND table_name='kmj_mail_messages' AND column_name IN ('external_recipient_extras','attachment_manifest_sha256')))::int")" == 1 ]] || {
  echo 'PG18_UPGRADE_ROLLBACK_SCHEMA=FAIL'; exit 1;
}
echo 'PG18_UPGRADE_ROLLBACK_PRESERVED_TENANTS=PASS'
[[ "$(query "$mail_fingerprint")" == "$mail_before" ]] || {
  echo 'PG18_UPGRADE_ROLLBACK_PRESERVED_LEGACY_MAIL=FAIL'; exit 1;
}
echo 'PG18_UPGRADE_ROLLBACK_PRESERVED_LEGACY_MAIL=PASS'

# Drop only our second empty-of-production, network-isolated synthetic DB.
docker exec -u postgres "$container" dropdb -h /var/run/postgresql \
  -U kmj_qa kmj_upgrade_qa >/dev/null
echo 'PG18_POPULATED_PRIOR_SCHEMA_UPGRADE=PASS'

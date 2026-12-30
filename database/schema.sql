CREATE TABLE IF NOT EXISTS admins (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    password TEXT NOT NULL,
    twofa_secret TEXT DEFAULT '',
    twofa_enabled INTEGER NOT NULL DEFAULT 0,
    twofa_backup TEXT DEFAULT '',
    must_change_password INTEGER NOT NULL DEFAULT 0,
    last_login_at TEXT,
    last_login_ip TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    password TEXT NOT NULL,
    twofa_secret TEXT DEFAULT '',
    twofa_enabled INTEGER NOT NULL DEFAULT 0,
    twofa_backup TEXT DEFAULT '',
    status INTEGER NOT NULL DEFAULT 1,
    newsletter_opt_in INTEGER NOT NULL DEFAULT 0,
    newsletter_opt_in_at TEXT,
    must_change_password INTEGER NOT NULL DEFAULT 0,
    share_balance INTEGER NOT NULL DEFAULT 0,
    show_balance INTEGER NOT NULL DEFAULT 1,
    piggy_enabled INTEGER NOT NULL DEFAULT 0,
    photo_path TEXT NOT NULL DEFAULT '',
    username TEXT NOT NULL DEFAULT '',
    last_login_at TEXT,
    last_login_ip TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS settings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    setting_key TEXT NOT NULL UNIQUE,
    setting_value TEXT NOT NULL,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS page_templates (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    html TEXT NOT NULL,
    css TEXT DEFAULT '',
    is_default INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS pages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    template_id INTEGER,
    excerpt TEXT DEFAULT '',
    content TEXT DEFAULT '',
    meta_title TEXT DEFAULT '',
    meta_description TEXT DEFAULT '',
    meta_keywords TEXT DEFAULT '',
    is_published INTEGER NOT NULL DEFAULT 0,
    is_home INTEGER NOT NULL DEFAULT 0,
    menu_order INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS visits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    path TEXT NOT NULL,
    method TEXT NOT NULL,
    ip_hash TEXT NOT NULL,
    ip TEXT DEFAULT '',
    user_agent TEXT DEFAULT '',
    referer TEXT DEFAULT '',
    user_id INTEGER,
    country TEXT DEFAULT '',
    browser TEXT DEFAULT '',
    os TEXT DEFAULT '',
    device TEXT DEFAULT '',
    visited_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_visits_path ON visits (path);
CREATE INDEX IF NOT EXISTS idx_visits_visited ON visits (visited_at);

CREATE TABLE IF NOT EXISTS family_members (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    relationship TEXT DEFAULT '',
    birthdate TEXT,
    notes TEXT DEFAULT '',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_members_user ON family_members (user_id);

CREATE TABLE IF NOT EXISTS accounts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    type TEXT NOT NULL DEFAULT 'checking',
    currency TEXT NOT NULL DEFAULT 'EUR',
    opening_balance REAL NOT NULL DEFAULT 0,
    balance_adjustment REAL NOT NULL DEFAULT 0,
    color TEXT DEFAULT '#1F5C45',
    is_archived INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_accounts_user ON accounts (user_id);

CREATE TABLE IF NOT EXISTS categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    type TEXT NOT NULL DEFAULT 'expense',
    color TEXT DEFAULT '#D4784A',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_categories_user ON categories (user_id);

CREATE TABLE IF NOT EXISTS transactions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    account_id INTEGER NOT NULL,
    category_id INTEGER,
    member_id INTEGER,
    type TEXT NOT NULL,
    transfer_to_user_id INTEGER,
    transfer_to_account_id INTEGER,
    amount REAL NOT NULL,
    description TEXT DEFAULT '',
    payment_method TEXT NOT NULL DEFAULT '',
    hide_from_family INTEGER NOT NULL DEFAULT 0,
    to_cash INTEGER NOT NULL DEFAULT 0,
    occurred_on TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_tx_user ON transactions (user_id);
CREATE INDEX IF NOT EXISTS idx_tx_date ON transactions (occurred_on);

CREATE TABLE IF NOT EXISTS accounting_ledgers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    subject TEXT NOT NULL DEFAULT '',
    invoice_on TEXT NOT NULL,
    description TEXT NOT NULL DEFAULT '',
    taxable_amount REAL NOT NULL DEFAULT 0,
    pension_fund_percent REAL NOT NULL DEFAULT 0,
    pension_fund_amount REAL NOT NULL DEFAULT 0,
    vat_percent REAL NOT NULL DEFAULT 0,
    vat_amount REAL NOT NULL DEFAULT 0,
    total_amount REAL NOT NULL DEFAULT 0,
    debit_amount REAL NOT NULL DEFAULT 0,
    credit_amount REAL NOT NULL DEFAULT 0,
    collection_days INTEGER,
    paid_on TEXT NOT NULL DEFAULT '',
    payment_description TEXT NOT NULL DEFAULT '',
    cost_center TEXT NOT NULL DEFAULT '',
    notes TEXT NOT NULL DEFAULT '',
    withholding_percent REAL NOT NULL DEFAULT 0,
    withholding_amount REAL NOT NULL DEFAULT 0,
    net_amount REAL NOT NULL DEFAULT 0,
    hide_from_family INTEGER NOT NULL DEFAULT 0,
    is_completed INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_ledgers_user ON accounting_ledgers (user_id);
CREATE INDEX IF NOT EXISTS idx_ledgers_subject ON accounting_ledgers (subject, invoice_on);
CREATE INDEX IF NOT EXISTS idx_ledgers_date ON accounting_ledgers (invoice_on);

CREATE TABLE IF NOT EXISTS accounting_ledger_attachments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ledger_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    original_name TEXT NOT NULL DEFAULT '',
    path TEXT NOT NULL,
    mime TEXT NOT NULL DEFAULT '',
    size_bytes INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_ledger_attachments_ledger ON accounting_ledger_attachments (ledger_id, id);
CREATE INDEX IF NOT EXISTS idx_ledger_attachments_user ON accounting_ledger_attachments (user_id, id);

CREATE TABLE IF NOT EXISTS budgets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    category_id INTEGER NOT NULL,
    amount REAL NOT NULL,
    period TEXT NOT NULL DEFAULT 'monthly',
    year INTEGER NOT NULL,
    month INTEGER,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_budgets_user ON budgets (user_id);

CREATE TABLE IF NOT EXISTS events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    member_id INTEGER,
    title TEXT NOT NULL,
    description TEXT DEFAULT '',
    location TEXT DEFAULT '',
    start_at TEXT NOT NULL,
    end_at TEXT,
    all_day INTEGER NOT NULL DEFAULT 0,
    color TEXT DEFAULT '#1F5C45',
    interested_user_id INTEGER,
    shared_with_family INTEGER NOT NULL DEFAULT 0,
    remind_before_minutes INTEGER NOT NULL DEFAULT 0,
    remind_from TEXT,
    remind_to TEXT,
    remind_all_day INTEGER NOT NULL DEFAULT 1,
    alert_muted INTEGER NOT NULL DEFAULT 0,
    cost_center TEXT NOT NULL DEFAULT '',
    url TEXT NOT NULL DEFAULT '',
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_events_user ON events (user_id);
CREATE INDEX IF NOT EXISTS idx_events_start ON events (start_at);

CREATE TABLE IF NOT EXISTS event_attachments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    event_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    original_name TEXT NOT NULL DEFAULT '',
    path TEXT NOT NULL,
    mime TEXT NOT NULL DEFAULT '',
    size_bytes INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_event_attachments_event ON event_attachments (event_id, id);
CREATE INDEX IF NOT EXISTS idx_event_attachments_user ON event_attachments (user_id, id);

CREATE TABLE IF NOT EXISTS deadlines (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    title TEXT NOT NULL,
    description TEXT DEFAULT '',
    due_on TEXT NOT NULL,
    amount REAL,
    color TEXT DEFAULT '#C45C26',
    is_active INTEGER NOT NULL DEFAULT 1,
    alert_muted INTEGER NOT NULL DEFAULT 0,
    shared_with_family INTEGER NOT NULL DEFAULT 0,
    remind_before_minutes INTEGER NOT NULL DEFAULT 0,
    remind_from TEXT,
    remind_to TEXT,
    remind_all_day INTEGER NOT NULL DEFAULT 1,
    payment_method TEXT NOT NULL DEFAULT '',
    installment_number INTEGER,
    installment_total INTEGER,
    installment_group_id TEXT NOT NULL DEFAULT '',
    recipient TEXT NOT NULL DEFAULT '',
    recipient_type TEXT NOT NULL DEFAULT '',
    cost_center TEXT NOT NULL DEFAULT '',
    payer_mode TEXT NOT NULL DEFAULT 'self',
    payer_user_id INTEGER,
    payer_other TEXT NOT NULL DEFAULT '',
    is_completed INTEGER NOT NULL DEFAULT 0,
    prevent_auto_complete INTEGER NOT NULL DEFAULT 0,
    is_archived INTEGER NOT NULL DEFAULT 0,
    archive_folder_id INTEGER,
    archived_at TEXT,
    url TEXT NOT NULL DEFAULT '',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_deadlines_user ON deadlines (user_id);
CREATE INDEX IF NOT EXISTS idx_deadlines_due ON deadlines (due_on);

CREATE TABLE IF NOT EXISTS deadline_attachments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    deadline_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    original_name TEXT NOT NULL DEFAULT '',
    path TEXT NOT NULL,
    mime TEXT NOT NULL DEFAULT '',
    size_bytes INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_deadline_attachments_deadline ON deadline_attachments (deadline_id, id);
CREATE INDEX IF NOT EXISTS idx_deadline_attachments_user ON deadline_attachments (user_id, id);

CREATE TABLE IF NOT EXISTS deadline_archive_folders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_deadline_archive_folders_user ON deadline_archive_folders (user_id);

CREATE TABLE IF NOT EXISTS households (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL DEFAULT 'Azienda',
    logo_path TEXT NOT NULL DEFAULT '',
    company_email TEXT NOT NULL DEFAULT '',
    smtp_host TEXT NOT NULL DEFAULT '',
    smtp_port TEXT NOT NULL DEFAULT '587',
    smtp_user TEXT NOT NULL DEFAULT '',
    smtp_pass TEXT NOT NULL DEFAULT '',
    smtp_encryption TEXT NOT NULL DEFAULT 'tls',
    smtp_from_name TEXT NOT NULL DEFAULT '',
    show_birthdays INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS household_users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    household_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL UNIQUE,
    role TEXT NOT NULL DEFAULT 'member',
    job_role TEXT NOT NULL DEFAULT 'collaboratore',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_household_users_house ON household_users (household_id);

CREATE TABLE IF NOT EXISTS banners (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    position TEXT NOT NULL,
    image_path TEXT NOT NULL DEFAULT '',
    target_url TEXT NOT NULL DEFAULT '',
    alt_text TEXT NOT NULL DEFAULT '',
    is_active INTEGER NOT NULL DEFAULT 1,
    starts_at TEXT,
    ends_at TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS banner_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    banner_id INTEGER NOT NULL,
    event_type TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_banner_events_banner ON banner_events (banner_id, event_type, created_at);

CREATE TABLE IF NOT EXISTS surveys (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    intro TEXT NOT NULL DEFAULT '',
    placement TEXT NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    is_required INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS survey_questions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    survey_id INTEGER NOT NULL,
    prompt TEXT NOT NULL,
    kind TEXT NOT NULL DEFAULT 'single',
    options TEXT NOT NULL DEFAULT '',
    sort_order INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS survey_responses (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    survey_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (survey_id, user_id)
);

CREATE TABLE IF NOT EXISTS survey_answers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    response_id INTEGER NOT NULL,
    question_id INTEGER NOT NULL,
    answer TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS cookie_choices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    analytics INTEGER NOT NULL DEFAULT 0,
    profiling INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS password_resets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL,
    token_hash TEXT NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_password_resets_email ON password_resets (email);

CREATE TABLE IF NOT EXISTS household_invites (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    household_id INTEGER NOT NULL,
    inviter_id INTEGER NOT NULL,
    email TEXT NOT NULL,
    token_hash TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    expires_at TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_household_invites_email ON household_invites (email, status);
CREATE INDEX IF NOT EXISTS idx_household_invites_house ON household_invites (household_id, status);

CREATE TABLE IF NOT EXISTS newsletter_recipients (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    newsletter_id INTEGER NOT NULL,
    email TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    sent_at TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_newsletter_recipients_status ON newsletter_recipients (newsletter_id, status);

CREATE TABLE IF NOT EXISTS shopping_lists (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    title TEXT NOT NULL,
    archived_at TEXT,
    shared_with_family INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_shopping_lists_user ON shopping_lists (user_id, archived_at);

CREATE TABLE IF NOT EXISTS shopping_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    list_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    label TEXT NOT NULL,
    is_done INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_shopping_items_list ON shopping_items (list_id, is_done, id);

CREATE TABLE IF NOT EXISTS contacts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    linked_user_id INTEGER,
    first_name TEXT NOT NULL DEFAULT '',
    last_name TEXT NOT NULL DEFAULT '',
    name_title TEXT NOT NULL DEFAULT '',
    middle_name TEXT NOT NULL DEFAULT '',
    company TEXT NOT NULL DEFAULT '',
    display_as TEXT NOT NULL DEFAULT '',
    file_as_mode TEXT NOT NULL DEFAULT 'last_first',
    job_title TEXT NOT NULL DEFAULT '',
    photo_path TEXT NOT NULL DEFAULT '',
    address TEXT NOT NULL DEFAULT '',
    address_type TEXT NOT NULL DEFAULT 'business',
    is_mailing_address INTEGER NOT NULL DEFAULT 1,
    phone TEXT NOT NULL DEFAULT '',
    phone_other TEXT NOT NULL DEFAULT '',
    phone_business TEXT NOT NULL DEFAULT '',
    phone_home TEXT NOT NULL DEFAULT '',
    phone_business_fax TEXT NOT NULL DEFAULT '',
    phone_mobile TEXT NOT NULL DEFAULT '',
    phone_row1_type TEXT NOT NULL DEFAULT 'business',
    phone_row2_type TEXT NOT NULL DEFAULT 'home',
    phone_row3_type TEXT NOT NULL DEFAULT 'business_fax',
    phone_row4_type TEXT NOT NULL DEFAULT 'mobile',
    email TEXT NOT NULL DEFAULT '',
    email2 TEXT NOT NULL DEFAULT '',
    email3 TEXT NOT NULL DEFAULT '',
    email_display TEXT NOT NULL DEFAULT '',
    pec TEXT NOT NULL DEFAULT '',
    website TEXT NOT NULL DEFAULT '',
    im_address TEXT NOT NULL DEFAULT '',
    notes TEXT NOT NULL DEFAULT '',
    birth_date TEXT,
    latitude REAL,
    longitude REAL,
    shared_with_family INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_contacts_user ON contacts (user_id);
CREATE INDEX IF NOT EXISTS idx_contacts_display ON contacts (user_id, display_as);

CREATE TABLE IF NOT EXISTS contact_notes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    contact_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    body TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_contact_notes_contact ON contact_notes (contact_id, id);

CREATE TABLE IF NOT EXISTS schema_migrations (
    version INTEGER PRIMARY KEY,
    applied_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS newsletters (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    subject TEXT NOT NULL,
    body_html TEXT NOT NULL,
    recipients INTEGER NOT NULL DEFAULT 0,
    sent_count INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS work_reports (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    report_date TEXT NOT NULL,
    weather TEXT NOT NULL DEFAULT '',
    job_number TEXT NOT NULL DEFAULT '',
    site_description TEXT NOT NULL DEFAULT '',
    client_name TEXT NOT NULL DEFAULT '',
    supervisor_name TEXT NOT NULL DEFAULT '',
    work_description TEXT NOT NULL DEFAULT '',
    notes TEXT NOT NULL DEFAULT '',
    duration_minutes INTEGER NOT NULL DEFAULT 0,
    personnel_json TEXT NOT NULL DEFAULT '[]',
    equipment_json TEXT NOT NULL DEFAULT '[]',
    materials_json TEXT NOT NULL DEFAULT '[]',
    subcontractors_json TEXT NOT NULL DEFAULT '[]',
    shared_with_family INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_work_reports_user ON work_reports (user_id, report_date);

CREATE TABLE IF NOT EXISTS work_report_attachments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_report_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    original_name TEXT NOT NULL DEFAULT '',
    path TEXT NOT NULL,
    mime TEXT NOT NULL DEFAULT '',
    size_bytes INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_work_report_attachments_report ON work_report_attachments (work_report_id, id);
CREATE INDEX IF NOT EXISTS idx_work_report_attachments_user ON work_report_attachments (user_id, id);

CREATE TABLE IF NOT EXISTS company_assets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    household_id INTEGER NOT NULL,
    kind TEXT NOT NULL,
    title TEXT NOT NULL DEFAULT '',
    original_name TEXT NOT NULL DEFAULT '',
    path TEXT NOT NULL,
    mime TEXT NOT NULL DEFAULT '',
    size_bytes INTEGER NOT NULL DEFAULT 0,
    share_mode TEXT NOT NULL DEFAULT 'private',
    folder_id INTEGER,
    supplier TEXT NOT NULL DEFAULT '',
    category TEXT NOT NULL DEFAULT '',
    cost_center TEXT NOT NULL DEFAULT '',
    description TEXT NOT NULL DEFAULT '',
    invoice_number TEXT NOT NULL DEFAULT '',
    document_date TEXT,
    currency TEXT NOT NULL DEFAULT 'EUR',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_company_assets_house ON company_assets (household_id, kind, id);
CREATE INDEX IF NOT EXISTS idx_company_assets_folder ON company_assets (household_id, kind, folder_id);

CREATE TABLE IF NOT EXISTS company_asset_folders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    household_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    kind TEXT NOT NULL,
    parent_id INTEGER,
    name TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_asset_folders_house ON company_asset_folders (household_id, kind, parent_id);
CREATE INDEX IF NOT EXISTS idx_asset_folders_parent ON company_asset_folders (parent_id);

CREATE TABLE IF NOT EXISTS warehouse_brands (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    household_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    notes TEXT NOT NULL DEFAULT '',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_wh_brands_house ON warehouse_brands (household_id, name);

CREATE TABLE IF NOT EXISTS warehouse_categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    household_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    notes TEXT NOT NULL DEFAULT '',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_wh_categories_house ON warehouse_categories (household_id, name);

CREATE TABLE IF NOT EXISTS warehouse_products (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    household_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    brand_id INTEGER,
    category_id INTEGER,
    sku TEXT NOT NULL DEFAULT '',
    name TEXT NOT NULL,
    unit TEXT NOT NULL DEFAULT 'pz',
    min_qty REAL NOT NULL DEFAULT 0,
    unit_cost REAL NOT NULL DEFAULT 0,
    location TEXT NOT NULL DEFAULT '',
    notes TEXT NOT NULL DEFAULT '',
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_wh_products_house ON warehouse_products (household_id, name);

CREATE TABLE IF NOT EXISTS warehouse_movements (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    household_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    kind TEXT NOT NULL,
    qty REAL NOT NULL,
    unit_cost REAL,
    supplier TEXT NOT NULL DEFAULT '',
    note TEXT NOT NULL DEFAULT '',
    happened_on TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_wh_moves_product ON warehouse_movements (product_id, happened_on, id);
CREATE INDEX IF NOT EXISTS idx_wh_moves_house ON warehouse_movements (household_id, happened_on);

CREATE TABLE IF NOT EXISTS company_asset_shares (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    asset_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (asset_id, user_id)
);

CREATE TABLE IF NOT EXISTS household_roles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    household_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    code TEXT NOT NULL DEFAULT '',
    description TEXT NOT NULL DEFAULT '',
    permissions TEXT NOT NULL DEFAULT '',
    is_active INTEGER NOT NULL DEFAULT 1,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_household_roles_house ON household_roles (household_id, sort_order, id);

CREATE TABLE IF NOT EXISTS household_people (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    household_id INTEGER NOT NULL,
    user_id INTEGER,
    role_id INTEGER,
    first_name TEXT NOT NULL DEFAULT '',
    last_name TEXT NOT NULL DEFAULT '',
    birth_date TEXT,
    address TEXT NOT NULL DEFAULT '',
    postal_code TEXT NOT NULL DEFAULT '',
    city TEXT NOT NULL DEFAULT '',
    province TEXT NOT NULL DEFAULT '',
    email TEXT NOT NULL DEFAULT '',
    phone TEXT NOT NULL DEFAULT '',
    contact_id INTEGER,
    photo_path TEXT NOT NULL DEFAULT '',
    is_active INTEGER NOT NULL DEFAULT 1,
    notes TEXT NOT NULL DEFAULT '',
    created_by INTEGER,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_household_people_house ON household_people (household_id, is_active, id);

CREATE TABLE IF NOT EXISTS household_person_documents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    person_id INTEGER NOT NULL,
    household_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    title TEXT NOT NULL DEFAULT '',
    original_name TEXT NOT NULL DEFAULT '',
    path TEXT NOT NULL,
    mime TEXT NOT NULL DEFAULT '',
    size_bytes INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_household_person_docs ON household_person_documents (person_id, id);

CREATE TABLE IF NOT EXISTS household_param_options (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    household_id INTEGER NOT NULL,
    catalog TEXT NOT NULL,
    option_key TEXT NOT NULL,
    option_label TEXT NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT,
    updated_at TEXT,
    UNIQUE (household_id, catalog, option_key)
);

CREATE INDEX IF NOT EXISTS idx_household_param_catalog ON household_param_options (household_id, catalog);

CREATE TABLE IF NOT EXISTS trash_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    entity_type TEXT NOT NULL,
    entity_id INTEGER NOT NULL,
    title TEXT NOT NULL,
    summary TEXT NOT NULL DEFAULT '',
    payload_json TEXT NOT NULL,
    deleted_at TEXT,
    created_at TEXT,
    updated_at TEXT
);

CREATE INDEX IF NOT EXISTS idx_trash_user ON trash_items (user_id, deleted_at);

CREATE TABLE IF NOT EXISTS ai_usage (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL DEFAULT 0,
    kind TEXT NOT NULL DEFAULT 'chat',
    model TEXT NOT NULL DEFAULT '',
    prompt_tokens INTEGER NOT NULL DEFAULT 0,
    completion_tokens INTEGER NOT NULL DEFAULT 0,
    total_tokens INTEGER NOT NULL DEFAULT 0,
    requests INTEGER NOT NULL DEFAULT 1,
    created_at TEXT
);

CREATE INDEX IF NOT EXISTS idx_ai_usage_day ON ai_usage (created_at);
CREATE INDEX IF NOT EXISTS idx_ai_usage_user ON ai_usage (user_id, created_at);

CREATE TABLE IF NOT EXISTS board_posts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    title TEXT NOT NULL DEFAULT '',
    body TEXT NOT NULL DEFAULT '',
    color TEXT NOT NULL DEFAULT '#F7E9A0',
    shared_with_family INTEGER NOT NULL DEFAULT 1,
    is_hidden INTEGER NOT NULL DEFAULT 0,
    created_at TEXT,
    updated_at TEXT
);

CREATE INDEX IF NOT EXISTS idx_board_posts_user ON board_posts (user_id, id);

CREATE TABLE IF NOT EXISTS board_post_attachments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    post_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    original_name TEXT NOT NULL DEFAULT '',
    path TEXT NOT NULL,
    mime TEXT NOT NULL DEFAULT '',
    size_bytes INTEGER NOT NULL DEFAULT 0,
    created_at TEXT
);

CREATE INDEX IF NOT EXISTS idx_board_att_post ON board_post_attachments (post_id, id);

CREATE TABLE IF NOT EXISTS board_post_reads (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    post_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    read_at TEXT,
    author_notified INTEGER NOT NULL DEFAULT 0,
    UNIQUE (post_id, user_id)
);

CREATE INDEX IF NOT EXISTS idx_board_reads_author ON board_post_reads (post_id, author_notified);

CREATE TABLE IF NOT EXISTS forecast_settings (
    household_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    account_ids_json TEXT NOT NULL DEFAULT '[]',
    alert_threshold REAL NOT NULL DEFAULT 0,
    collection_view TEXT NOT NULL DEFAULT 'due',
    horizon_days INTEGER NOT NULL DEFAULT 30,
    include_open_quotes INTEGER NOT NULL DEFAULT 0,
    vat_period TEXT NOT NULL DEFAULT 'monthly',
    tax_profit_coeff REAL NOT NULL DEFAULT 0,
    tax_rate REAL NOT NULL DEFAULT 0,
    tax_contrib_rate REAL NOT NULL DEFAULT 0,
    margin_threshold REAL NOT NULL DEFAULT 0,
    default_hourly_cost REAL NOT NULL DEFAULT 0,
    weekly_email INTEGER NOT NULL DEFAULT 0,
    weekly_token TEXT NOT NULL DEFAULT '',
    updated_at TEXT,
    PRIMARY KEY (household_id, user_id)
);

CREATE TABLE IF NOT EXISTS forecast_recurring (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    household_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    title TEXT NOT NULL,
    amount REAL NOT NULL DEFAULT 0,
    direction TEXT NOT NULL DEFAULT 'out',
    cadence TEXT NOT NULL DEFAULT 'monthly',
    next_on TEXT NOT NULL,
    source_key TEXT NOT NULL DEFAULT '',
    confirmed INTEGER NOT NULL DEFAULT 0,
    created_at TEXT
);

CREATE TABLE IF NOT EXISTS forecast_invoice_overrides (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    household_id INTEGER NOT NULL,
    commercial_doc_id INTEGER NOT NULL,
    expected_on TEXT NOT NULL DEFAULT '',
    excluded INTEGER NOT NULL DEFAULT 0,
    updated_at TEXT,
    UNIQUE (household_id, commercial_doc_id)
);

CREATE TABLE IF NOT EXISTS forecast_scenarios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    household_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    created_at TEXT
);

CREATE TABLE IF NOT EXISTS forecast_scenario_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    scenario_id INTEGER NOT NULL,
    kind TEXT NOT NULL,
    source_key TEXT NOT NULL DEFAULT '',
    title TEXT NOT NULL DEFAULT '',
    amount REAL NOT NULL DEFAULT 0,
    on_date TEXT NOT NULL DEFAULT '',
    cadence TEXT NOT NULL DEFAULT 'once',
    created_at TEXT
);

CREATE TABLE IF NOT EXISTS forecast_vat_credits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    household_id INTEGER NOT NULL,
    period_key TEXT NOT NULL,
    amount REAL NOT NULL DEFAULT 0,
    updated_at TEXT,
    UNIQUE (household_id, period_key)
);

CREATE TABLE IF NOT EXISTS forecast_hourly_rates (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    household_id INTEGER NOT NULL,
    person_key TEXT NOT NULL,
    hourly_cost REAL NOT NULL DEFAULT 0,
    updated_at TEXT,
    UNIQUE (household_id, person_key)
);

CREATE TABLE IF NOT EXISTS forecast_material_costs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    household_id INTEGER NOT NULL,
    description TEXT NOT NULL,
    unit_cost REAL NOT NULL DEFAULT 0,
    updated_at TEXT,
    UNIQUE (household_id, description)
);

CREATE TABLE IF NOT EXISTS user_menu_prefs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    household_id INTEGER NOT NULL,
    prefs_json TEXT NOT NULL DEFAULT '{}',
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (user_id, household_id)
);

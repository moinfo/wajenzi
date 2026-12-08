<?php

namespace App\Support;

/**
 * Maps tables whose "creator/actor" column references users.id directly to the
 * business module they belong to, for the System Usage Report.
 *
 * Only tables that can be attributed to an individual user are listed here.
 * Tables keyed by staff_id (most of Payroll and HR) or with no actor column at
 * all (e.g. Messages/SMS) can't be tied to a specific user account and are
 * intentionally left out — their usage shows up elsewhere (per-module record
 * counts), not in this per-user breakdown.
 */
class SystemUsageMap
{
    /**
     * @return array<string, array{0: string, 1: string}> table => [actor column, module label]
     */
    public static function sourceTables(): array
    {
        return [
            'architect_bonus_tasks'          => ['created_by', 'Architect Bonus'],
            'billing_documents'              => ['created_by', 'Billing'],
            'boq_templates'                  => ['created_by', 'BOQ / Construction Templates'],
            'kpi_reviews'                    => ['created_by', 'KPI / Performance Reviews'],
            'leads'                          => ['created_by', 'Leads / CRM'],
            'sales'                          => ['create_by_id', 'Leads / CRM'],
            'project_assignments'            => ['user_id', 'Projects (Core)'],
            'project_schedules'              => ['created_by', 'Projects (Core)'],
            'projects'                       => ['create_by_id', 'Projects (Core)'],
            'project_system_backups'         => ['created_by', 'Projects (Core)'],
            'project_site_visits'            => ['create_by_id', 'Projects (Core)'],
            'site_paylogs'                   => ['created_by', 'Site Payments & Reports'],
            'site_payment_requests'          => ['created_by', 'Site Payments & Reports'],
            'sites'                          => ['created_by', 'Site Payments & Reports'],
            'site_supervisor_assignments'    => ['user_id', 'Site Payments & Reports'],
            'project_expenses'               => ['created_by', 'Site Payments & Reports'],
            'supplier_quotations'            => ['created_by', 'Procurement / Purchases'],
            'purchases'                      => ['create_by_id', 'Procurement / Purchases'],
            'quotation_comparisons'          => ['approved_by', 'Procurement / Purchases'],
            'attendances'                    => ['user_id', 'Attendance'],
            'approvals'                      => ['user_id', 'Approvals'],
            'process_approvals'              => ['user_id', 'Approvals'],
            'leave_requests'                 => ['user_id', 'Loans / Leave'],
            'content_creator_crew'           => ['user_id', 'Content Creator / Social Media'],
            'content_creator_task_comments'  => ['user_id', 'Content Creator / Social Media'],
            'content_creator_tasks'          => ['created_by', 'Content Creator / Social Media'],
            'field_marketing_sessions'       => ['created_by', 'Field Marketing'],
            'field_marketing_targets'        => ['created_by', 'Field Marketing'],
            'field_marketing_visits'         => ['created_by', 'Field Marketing'],
            'field_territories'              => ['created_by', 'Field Marketing'],
            'whatsapp_ad_campaigns'          => ['created_by', 'WhatsApp Marketing'],
            'whatsapp_contacts'              => ['created_by', 'WhatsApp Marketing'],
            'whatsapp_contact_calls'         => ['created_by', 'WhatsApp Marketing'],
            'project_boq_templates'          => ['created_by', 'BOQ / Construction Templates'],
            'project_boq_plans'              => ['created_by', 'BOQ / Construction Templates'],
            'project_service_designs'        => ['created_by', 'Design / Structural Services'],
            'project_service_design_stages'  => ['approved_by', 'Design / Structural Services'],
            'project_structural_designs'     => ['created_by', 'Design / Structural Services'],
            'project_structural_design_stages' => ['approved_by', 'Design / Structural Services'],
            'project_clients'                => ['create_by_id', 'Client Portal'],
            'vat_payments'                   => ['create_by_id', 'Tax / Statutory'],
            'material_transfers'             => ['approved_by', 'Materials & Stock'],
            'project_material_requests'      => ['approved_by', 'Materials & Stock'],
            'petty_cash_refill_requests'     => ['create_by_id', 'Imprest / Petty Cash'],
            'imprest_requests'               => ['create_by_id', 'Imprest / Petty Cash'],
            'asset_properties'               => ['user_id', 'Assets'],
            'users_permissions'              => ['user_id', 'Legacy RBAC (Permissions)'],
            'assign_user_groups'             => ['user_id', 'User Groups / Access'],
            'sync_logs'                      => ['user_id', 'Mobile Sync'],
            'device_tokens'                  => ['user_id', 'Device Registration'],
        ];
    }
}

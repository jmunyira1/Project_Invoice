<?php

namespace App\Controllers;

use App\Entities\BaseEntity;
use App\Models\ClientModel;
use App\Models\ProjectModel;
use CodeIgniter\I18n\Time;

class Dashboard extends BaseController
{
    public function index(): string
    {
        $org      = $this->org();
        $db       = db_connect();
        $month    = Time::now()->format('Y-m-01');
        $projects = model(ProjectModel::class);

        $revenue = $db->query(
            'SELECT COALESCE(SUM(amount), 0) AS total,
                    COALESCE(SUM(CASE WHEN paid_on >= ? AND paid_on < ? + INTERVAL 1 MONTH THEN amount ELSE 0 END), 0) AS this_month
             FROM payments WHERE organisation_id = ?',
            [$month, $month, $org->id],
        )->getRow();

        $recentProjects = $projects->where('organisation_id', $org->id)
            ->orderBy('created_at', 'DESC')->orderBy('id', 'DESC')->findAll(6);
        BaseEntity::preload($recentProjects, 'client', ClientModel::class, 'client_id');

        $recentPayments = $db->query(
            'SELECT p.*, pr.title AS project_title, c.name AS client_name
             FROM payments p
             JOIN projects pr ON pr.id = p.project_id
             JOIN clients c ON c.id = pr.client_id
             WHERE p.organisation_id = ?
             ORDER BY p.paid_on DESC, p.id DESC LIMIT 5',
            [$org->id],
        )->getResult();

        // Sent invoices that are not fully paid. Their balances are the
        // "Outstanding" figure, and the first few are listed.
        $unpaid = $db->query(
            "SELECT d.id, d.number, d.issue_date, d.due_date, c.name AS client_name, pr.title AS project_title,
                    dl.total, COALESCE(p.paid, 0) AS paid, dl.total - COALESCE(p.paid, 0) AS balance
             FROM documents d
             JOIN projects pr ON pr.id = d.project_id
             JOIN clients c ON c.id = pr.client_id
             JOIN (SELECT document_id, SUM(total_price + ROUND(total_price * tax_rate / 100, 2)) AS total
                   FROM document_lines GROUP BY document_id) dl ON dl.document_id = d.id
             LEFT JOIN (SELECT document_id, SUM(amount) AS paid
                        FROM payments WHERE document_id IS NOT NULL GROUP BY document_id) p ON p.document_id = d.id
             WHERE d.organisation_id = ? AND d.type = 'invoice' AND d.sent_at IS NOT NULL
               AND dl.total - COALESCE(p.paid, 0) > 0
             ORDER BY d.due_date IS NULL, d.due_date, d.id",
            [$org->id],
        )->getResult();

        $statusCounts = $projects->statusCounts($org->id);

        return view('dashboard/index', [
            'currency'            => $org->currency,
            'totalRevenue'        => (float) $revenue->total,
            'monthRevenue'        => (float) $revenue->this_month,
            'outstanding'         => array_sum(array_column($unpaid, 'balance')),
            'activeProjects'      => ($statusCounts['active'] ?? 0) + ($statusCounts['quoted'] ?? 0),
            'projectStatusCounts' => $statusCounts,
            'recentProjects'      => $recentProjects,
            'recentPayments'      => $recentPayments,
            'unpaidInvoices'      => array_slice($unpaid, 0, 8),
        ]);
    }
}

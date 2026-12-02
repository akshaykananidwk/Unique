<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Acl;
use App\Core\DB;
use App\Core\Logger;
use App\Core\Uploader;
use App\Core\View;
use App\Core\WaEvents;
use App\Core\Whatsapp;
use App\Models\Designers;
use App\Models\NextAction;
use App\Models\OrderService;
use App\Models\Status;

class OrderController extends Controller
{
    /**
     * The Orders filter, understood in exactly one place.
     *
     * The screen, the printed sheet and the Excel file all read the same query string, so
     * what you print is always what you were looking at — including a hand-picked set of
     * rows, which arrives as ?ids=3,7,9.
     *
     * @return array{where:string, params:array, described:array<int,string>,
     *               person_id:int, person_role:string, person_name:?string, ids:array<int,int>}
     */
    private function orderFilter(): array
    {
        $where = ['o.deleted_at IS NULL'];
        $params = [];
        $described = [];

        // Hand-picked rows win over everything else: the user ticked exactly these.
        $ids = array_values(array_filter(array_map(
            'intval',
            preg_split('/[^0-9]+/', (string)($_GET['ids'] ?? '')) ?: []
        )));
        $ids = array_slice(array_unique($ids), 0, 500);
        if ($ids) {
            $where[] = 'o.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            array_push($params, ...$ids);
            $described[] = count($ids) . ' selected ' . (count($ids) === 1 ? 'order' : 'orders');
        }

        $status = trim((string)($_GET['status'] ?? ''));
        if ($status === 'overdue') {
            $where[] = "o.due_date < NOW() AND o.status NOT IN ('delivered','completed','cancelled')";
            $described[] = 'Overdue only';
        } elseif ($status === 'needs_review') {
            $where[] = 'o.needs_review = 1';
            $described[] = 'Needs review';
        } elseif ($status === 'pending') {
            // The dropdown says "still pending (not delivered)", so that is what it means —
            // on the screen and on the sheet alike.
            $where[] = "o.status NOT IN ('delivered','completed','cancelled')";
            $described[] = 'Still pending';
        } elseif ($status !== '') {
            $where[] = 'o.status = ?';
            $params[] = $status;
            $described[] = 'Status: ' . Status::label($status);
        }

        $q = trim((string)($_GET['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(o.job_no LIKE ? OR c.name LIKE ? OR c.phone LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
            $described[] = 'Search: ' . $q;
        }
        if (!empty($_GET['from'])) {
            $where[] = 'DATE(o.order_date) >= ?';
            $params[] = $_GET['from'];
            $described[] = 'From ' . fmt_date((string)$_GET['from']);
        }
        if (!empty($_GET['to'])) {
            $where[] = 'DATE(o.order_date) <= ?';
            $params[] = $_GET['to'];
            $described[] = 'To ' . fmt_date((string)$_GET['to']);
        }

        // Whose work is this? Lets one person's pending list be printed and handed to them.
        $personId = (int)($_GET['person'] ?? 0);
        $personRole = in_array($_GET['person_role'] ?? '', ['designer', 'taken', 'accepted'], true)
            ? $_GET['person_role'] : 'designer';
        $personName = null;
        if ($personId > 0) {
            $personName = DB::val('SELECT name FROM `' . tbl('users') . '` WHERE id = ?', [$personId]);
            if ($personRole === 'taken') {
                $where[] = 'o.taken_by_user_id = ?';
                $params[] = $personId;
                $described[] = 'Orders taken by ' . $personName;
            } elseif ($personRole === 'accepted') {
                $where[] = 'o.accepted_by_user_id = ?';
                $params[] = $personId;
                $described[] = 'Accepted by ' . $personName;
            } else {
                $where[] = 'EXISTS (SELECT 1 FROM `' . tbl('order_items') . '` oi
                                    WHERE oi.order_id = o.id AND oi.assigned_designer_id = ?)';
                $params[] = $personId;
                $described[] = 'Design work of ' . $personName;
            }
        }

        return [
            'where' => implode(' AND ', $where),
            'params' => $params,
            'described' => $described,
            'person_id' => $personId,
            'person_role' => $personRole,
            'person_name' => $personName !== null ? (string)$personName : null,
            'ids' => $ids,
        ];
    }

    /**
     * Which column the list may be sorted by, and the SQL behind each. Nothing outside this
     * map ever reaches an ORDER BY.
     *
     * @return array<string,string>
     */
    private function sortColumns(): array
    {
        return [
            'customer' => 'c.name',
            'job' => 'o.job_no',
            'date' => 'o.order_date',
            'due' => 'o.due_date',
            'status' => 'o.status',
            // Whoever took the design work. An order with several lines sorts by the first
            // name on it, which is what a list of names reads as anyway.
            'designer' => '(SELECT MIN(us.name) FROM `' . tbl('order_items') . '` ois
                            JOIN `' . tbl('users') . '` us ON us.id = ois.assigned_designer_id
                            WHERE ois.order_id = o.id)',
            'total' => 'o.total',
            'balance' => 'o.balance_amount',
        ];
    }

    /** @return array{0:string,1:string,2:string} order-by SQL, sort key, direction */
    private function orderSort(): array
    {
        $sort = (string)($_GET['sort'] ?? '');
        $dir = strtolower((string)($_GET['dir'] ?? '')) === 'asc' ? 'ASC' : 'DESC';
        $columns = $this->sortColumns();
        if (!isset($columns[$sort])) {
            return ['o.created_at DESC', '', 'desc'];
        }
        // NULL due dates belong at the end whichever way it is sorted — a job with no date
        // is not the most urgent thing in the shop.
        $col = $columns[$sort];
        $nulls = $sort === 'due' ? $col . ' IS NULL, ' : '';
        return [$nulls . $col . ' ' . $dir . ', o.id DESC', $sort, strtolower($dir)];
    }

    public function index(): void
    {
        Acl::require('order.view');
        [$bw, $bp, $selectedBranch] = $this->branchScope('o.branch_id');
        $f = $this->orderFilter();
        $whereSql = $bw . ' AND ' . $f['where'];
        $params = array_merge($bp, $f['params']);
        [$orderBy, $sort, $dir] = $this->orderSort();
        $status = trim((string)($_GET['status'] ?? ''));
        $q = trim((string)($_GET['q'] ?? ''));
        $personId = $f['person_id'];
        $personRole = $f['person_role'];

        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 25;
        $total = (int)DB::val(
            'SELECT COUNT(*) FROM `' . tbl('orders') . '` o JOIN `' . tbl('customers') . "` c ON c.id=o.customer_id WHERE $whereSql",
            $params
        );
        $orders = DB::all(
            'SELECT o.*, c.name AS customer_name, c.phone AS customer_phone, b.name AS branch_name,
                    -- Who took the design work, as id:name pairs so the name can link to
                    -- that person\'s own list. Cancelled lines do not count.
                    (SELECT GROUP_CONCAT(DISTINCT CONCAT(u2.id, \':\', u2.name) SEPARATOR \'|\')
                     FROM `' . tbl('order_items') . '` oi2
                     JOIN `' . tbl('users') . '` u2 ON u2.id = oi2.assigned_designer_id
                     WHERE oi2.order_id = o.id AND oi2.status <> \'cancelled\') AS designers_raw
             FROM `' . tbl('orders') . '` o
             JOIN `' . tbl('customers') . '` c ON c.id = o.customer_id
             JOIN `' . tbl('branches') . "` b ON b.id = o.branch_id
             WHERE $whereSql ORDER BY $orderBy LIMIT $perPage OFFSET " . (($page - 1) * $perPage),
            $params
        );
        // What the whole filtered set comes to, not just this page — the figure that gets
        // read out when the sheet is handed over.
        $sums = DB::get(
            'SELECT COALESCE(SUM(o.total),0) AS total, COALESCE(SUM(o.balance_amount),0) AS balance
             FROM `' . tbl('orders') . '` o
             JOIN `' . tbl('customers') . "` c ON c.id = o.customer_id
             WHERE $whereSql",
            $params
        ) ?: ['total' => 0, 'balance' => 0];

        $branches = DB::all('SELECT id, name FROM `' . tbl('branches') . '` WHERE is_active = 1 ORDER BY sort_order');
        $staff = DB::all('SELECT id, name FROM `' . tbl('users') . '` WHERE is_active = 1 AND deleted_at IS NULL ORDER BY name');
        $this->render('orders/index', compact('orders', 'branches', 'selectedBranch', 'total', 'page', 'perPage',
            'status', 'q', 'staff', 'personId', 'personRole', 'sort', 'dir', 'sums'));
    }

    /**
     * The same list as a spreadsheet.
     *
     * Whatever is on the screen — a filter, a search, or a handful of ticked rows — comes
     * out as one file that opens straight in Excel, with the money as plain numbers so it
     * can be totted up there.
     */
    public function export(): void
    {
        Acl::require('order.view');
        $f = $this->orderFilter();
        $whereSql = $f['where'];
        [$orderBy] = $this->orderSort();

        $rows = DB::all(
            'SELECT o.*, c.name AS customer_name, c.phone AS customer_phone,
                    cc.name AS contact_name, ut.name AS taken_by,
                    (SELECT GROUP_CONCAT(DISTINCT oi.item_name_snapshot SEPARATOR ", ")
                     FROM `' . tbl('order_items') . '` oi WHERE oi.order_id = o.id) AS items,
                    (SELECT GROUP_CONCAT(DISTINCT u.name SEPARATOR ", ")
                     FROM `' . tbl('order_items') . '` oi
                     JOIN `' . tbl('users') . '` u ON u.id = oi.assigned_designer_id
                     WHERE oi.order_id = o.id) AS designers
             FROM `' . tbl('orders') . '` o
             JOIN `' . tbl('customers') . '` c ON c.id = o.customer_id
             LEFT JOIN `' . tbl('customer_contacts') . '` cc ON cc.id = o.contact_id
             LEFT JOIN `' . tbl('users') . "` ut ON ut.id = o.taken_by_user_id
             WHERE $whereSql ORDER BY $orderBy",
            $f['params']
        );

        $this->exportCsv('orders', [
            'Job No', 'Customer', 'Phone', 'Contact Person', 'Order Date', 'Due Date', 'Status',
            'Items', 'Designer', 'Taken By', 'Priority', 'Total', 'Paid', 'Discount', 'Balance', 'Note',
        ], array_map(fn($o) => [
            $o['job_no'],
            $o['customer_name'],
            $o['customer_phone'],
            $o['contact_name'],
            $o['order_date'] ? fmt_date($o['order_date'], true) : '',
            $o['due_date'] ? fmt_date($o['due_date'], true) : '',
            Status::label((string)$o['status']),
            $o['items'],
            $o['designers'],
            $o['taken_by'],
            ucfirst((string)$o['priority']),
            number_format((float)$o['total'], 2, '.', ''),
            number_format((float)$o['paid_amount'], 2, '.', ''),
            number_format((float)($o['settled_discount'] ?? 0), 2, '.', ''),
            number_format((float)$o['balance_amount'], 2, '.', ''),
            $o['customer_note'],
        ], $rows));
    }

    /**
     * The filtered order list as a printable sheet.
     *
     * The point is the daily hand-out: filter to one person and one status, print, and give
     * it to them — "this is what you still have on". So it prints EVERY match, not just the
     * page on screen, and it carries the filter in words at the top.
     */
    public function printList(): void
    {
        Acl::require('order.view');
        $f = $this->orderFilter();
        $whereSql = $f['where'];
        [$orderBy] = $this->orderSort();
        // A sheet with no sort asked for reads best by due date: the most urgent at the top.
        if (empty($_GET['sort'])) {
            $orderBy = 'o.due_date IS NULL, o.due_date, o.job_no';
        }

        // No LIMIT: the sheet is the whole filtered list, not one screen of it.
        $orders = DB::all(
            'SELECT o.*, c.name AS customer_name, c.phone AS customer_phone,
                    cc.name AS contact_name,
                    (SELECT GROUP_CONCAT(DISTINCT oi.item_name_snapshot SEPARATOR ", ")
                     FROM `' . tbl('order_items') . '` oi WHERE oi.order_id = o.id) AS items,
                    (SELECT GROUP_CONCAT(DISTINCT u.name SEPARATOR ", ")
                     FROM `' . tbl('order_items') . '` oi
                     JOIN `' . tbl('users') . '` u ON u.id = oi.assigned_designer_id
                     WHERE oi.order_id = o.id) AS designers
             FROM `' . tbl('orders') . '` o
             JOIN `' . tbl('customers') . '` c ON c.id = o.customer_id
             LEFT JOIN `' . tbl('customer_contacts') . "` cc ON cc.id = o.contact_id
             WHERE $whereSql
             ORDER BY $orderBy",
            $f['params']
        );

        $branch = DB::get('SELECT * FROM `' . tbl('branches') . '` WHERE id = ?', [Acl::mainBranchId()]);
        $filterText = $f['described'] ? implode(' · ', $f['described']) : 'All orders';
        $personName = $f['person_name'];
        \App\Core\View::render(
            'orders/print_list',
            compact('orders', 'branch', 'filterText', 'personName'),
            'layouts/print'
        );
    }

    public function kanban(): void
    {
        Acl::require('order.view');
        [$bw, $bp] = $this->branchScope('o.branch_id');
        $items = DB::all(
            'SELECT oi.*, o.job_no, o.priority, o.id AS order_id, c.name AS customer_name, u.name AS designer_name
             FROM `' . tbl('order_items') . '` oi
             JOIN `' . tbl('orders') . '` o ON o.id = oi.order_id
             JOIN `' . tbl('customers') . '` c ON c.id = o.customer_id
             LEFT JOIN `' . tbl('users') . "` u ON u.id = oi.assigned_designer_id
             WHERE $bw AND o.deleted_at IS NULL AND o.is_cancelled = 0
               AND oi.status NOT IN ('delivered','completed','cancelled')
             ORDER BY oi.due_date ASC",
            $bp
        );
        $columns = [];
        foreach (array_keys(Status::RANKS) as $statusKey) {
            if (in_array($statusKey, ['delivered', 'completed'], true)) {
                continue;
            }
            $columns[$statusKey] = [];
        }
        foreach ($items as $item) {
            // Retired legacy stages fall back to their own column so nothing silently disappears.
            $columns[$item['status']][] = $item;
        }
        $this->render('orders/kanban', compact('columns'));
    }

    public function create(): void
    {
        Acl::require('order.create');
        $branchIds = Acl::branchIds();
        $marks = implode(',', array_fill(0, max(1, count($branchIds)), '?'));
        $branches = $branchIds
            ? DB::all('SELECT * FROM `' . tbl('branches') . "` WHERE id IN ($marks) AND is_active = 1 ORDER BY sort_order", $branchIds)
            : [];
        $categories = DB::all(
            'SELECT * FROM `' . tbl('categories') . '` WHERE is_active = 1 ORDER BY sort_order, name'
        );
        // Anyone whose role can upload proofs counts as a designer — see App\Models\Designers.
        $designers = Designers::all();
        $staff = DB::all(
            'SELECT id, name FROM `' . tbl('users') . '` WHERE is_active = 1 AND deleted_at IS NULL ORDER BY name'
        );
        // Item names are free text now; offer what has been typed before as suggestions.
        $nameSuggestions = array_column(DB::all(
            'SELECT DISTINCT item_name_snapshot AS n FROM `' . tbl('order_items') . '` ORDER BY n LIMIT 400'
        ), 'n');
        $this->render('orders/create', compact('branches', 'categories', 'designers', 'staff', 'nameSuggestions'));
    }

    public function store(): void
    {
        Acl::require('order.create');
        // Single shop: every order belongs to the one Main Branch, whatever was posted.
        $branchId = Acl::mainBranchId();

        $itemsRaw = json_decode((string)($_POST['items_json'] ?? '[]'), true);
        if (!is_array($itemsRaw) || count($itemsRaw) === 0) {
            $this->backToCreate('Add at least one item to the order.');
        }
        // Checked here as well as in the browser: a form can always reach the server without
        // the browser's own checks running, and losing a full order to that is not acceptable.
        if (trim((string)($_POST['customer_phone'] ?? '')) === '') {
            $this->backToCreate('Enter the customer’s mobile number.');
        }
        // A number already in the book brings its own account, so a name is only needed when
        // this is a genuinely new one and no existing customer was picked.
        if (empty($_POST['customer_id'])
            && trim((string)($_POST['customer_name'] ?? '')) === ''
            && !\App\Models\CustomerBook::findAllByPhone((string)($_POST['customer_phone'] ?? ''))) {
            $this->backToCreate('This is a new customer — enter the customer or company name.');
        }

        try {
            $result = OrderService::createOrder([
                'source' => 'counter',
                'user_id' => (int)$this->user['id'],
                'branch_id' => $branchId,
                // Blank job number = generate the next one automatically.
                'job_no' => trim((string)($_POST['job_no'] ?? '')),
                'order_date' => $_POST['order_date'] ?? null,
                'customer' => [
                    // id = an existing account this number should be added to (the Tata case)
                    'id' => $_POST['customer_id'] ?? null,
                    'phone' => $_POST['customer_phone'] ?? '',
                    'name' => $_POST['customer_name'] ?? '',
                    'contact_name' => $_POST['contact_name'] ?? '',
                    // "Another firm on this number" — open a second account deliberately.
                    'new_firm' => !empty($_POST['new_firm']),
                    'whatsapp' => $_POST['customer_whatsapp'] ?? '',
                    'address' => $_POST['customer_address'] ?? '',
                    'gstin' => $_POST['customer_gstin'] ?? '',
                ],
                'priority' => in_array($_POST['priority'] ?? '', ['normal', 'urgent', 'rush'], true) ? $_POST['priority'] : 'normal',
                'delivery_type' => ($_POST['delivery_type'] ?? '') === 'delivery' ? 'delivery' : 'pickup',
                'delivery_address' => $_POST['delivery_address'] ?? null,
                'customer_note' => $_POST['customer_note'] ?? null,
                'internal_note' => $_POST['internal_note'] ?? null,
                'accepted_by_user_id' => !empty($_POST['accepted_by_user_id'])
                    ? (int)$_POST['accepted_by_user_id'] : (int)$this->user['id'],
                'delivery_charge' => (float)($_POST['delivery_charge'] ?? 0),
                'items' => $itemsRaw,
                'advance' => [
                    'amount' => (float)($_POST['advance_amount'] ?? 0),
                    'mode' => $_POST['advance_mode'] ?? 'cash',
                    'reference' => $_POST['advance_reference'] ?? null,
                ],
                // Yes/No popup on save: '0' = don't WhatsApp the customer the confirmation.
                'notify_customer' => ($_POST['notify_customer'] ?? '1') !== '0',
            ]);
        } catch (\Throwable $e) {
            // The counter cannot act on a driver message; say which box is at fault instead.
            $this->backToCreate(friendly_db_error($e));
        }

        $this->storeReferenceFiles((int)$result['order_id']);

        flash('success', 'Order ' . $result['job_no'] . ' saved.');
        redirect(admin_url('orders/' . $result['order_id'] . '?print=1'));
    }

    /** Name who made this job, for the bill. Blank means "follow the designer". */
    /**
     * Give an order a different job number.
     *
     * The number is what the shop calls the job by, so it has to be free to re-type — but
     * it also has to stay one of a kind, because the challan, the search box and every
     * list find a job by it. A soft-deleted order still holds its number: the unique key
     * covers those rows too, so they are counted here as taken.
     *
     * @throws \RuntimeException with a message meant to be shown as it is
     */
    private function applyJobNo(array $order, string $raw): string
    {
        $jobNo = trim($raw);
        if ($jobNo === '' || $jobNo === (string)$order['job_no']) {
            return (string)$order['job_no'];
        }
        if (mb_strlen($jobNo) > 40) {
            throw new \RuntimeException('A job number can be at most 40 characters.');
        }
        $taken = DB::get(
            'SELECT id, deleted_at FROM `' . tbl('orders') . '` WHERE job_no = ? AND id <> ?',
            [$jobNo, (int)$order['id']]
        );
        if ($taken) {
            // A deleted order gives its number up, so anything still holding one is live.
            throw new \RuntimeException(
                'Job number “' . $jobNo . '” is already used by another order.'
            );
        }
        Logger::activity('order', 'job_no', 'order', (int)$order['id'],
            'Job number ' . $order['job_no'] . ' → ' . $jobNo);
        return $jobNo;
    }

    /**
     * Re-type a job number straight from the list.
     *
     * The counter writes a number on the slip before the job is entered, so the one the
     * system made up has to be correctable without opening the whole order.
     */
    public function setJobNo(string $id): void
    {
        Acl::require('order.edit');
        $order = $this->findOrder((int)$id);
        $back = safe_back($_POST['back'] ?? '', admin_url('orders'));
        try {
            $jobNo = $this->applyJobNo($order, (string)($_POST['job_no'] ?? ''));
            if ($jobNo !== (string)$order['job_no']) {
                DB::update('orders', ['job_no' => $jobNo, 'updated_at' => now()], ['id' => (int)$id]);
                flash('success', 'Job number changed to ' . e($jobNo) . '.');
            }
        } catch (\Throwable $e) {
            flash('danger', e($e->getMessage()));
        }
        redirect($back);
    }

    public function setPreparedBy(string $id): void
    {
        Acl::require('order.edit');
        $order = $this->findOrder((int)$id);
        $userId = (int)($_POST['prepared_by_user_id'] ?? 0);
        if ($userId > 0 && !Designers::canDesign($userId)) {
            flash('danger', 'That user cannot be credited with design work.');
            redirect(admin_url('orders/' . $id));
        }
        DB::update('orders', [
            'prepared_by_user_id' => $userId > 0 ? $userId : null,
            'updated_at' => now(),
        ], ['id' => (int)$id]);
        Logger::activity('order', 'prepared_by', 'order', (int)$id,
            'Prepared By set on ' . $order['job_no']);
        flash('success', $userId > 0 ? 'Prepared By set.' : 'Prepared By will print blank.');
        redirect(admin_url('orders/' . $id));
    }

    /**
     * The three names a bill carries.
     *
     *   Order By    — who wrote the order up at the counter
     *   Prepared By — who actually made the job (the designer, unless someone is named)
     *   Prepaid By  — who took the advance at the counter
     *
     * @return array{order_by:?string,prepared_by:?string,prepaid_by:?string,advance:float}
     */
    private function orderCredits(int $orderId, array $order): array
    {
        $name = static function ($userId): ?string {
            $userId = (int)$userId;
            return $userId > 0
                ? (DB::val('SELECT name FROM `' . tbl('users') . '` WHERE id = ?', [$userId]) ?: null)
                : null;
        };

        // Only ever the name that was set by hand. It used to fall back to the designer,
        // which meant a name appeared on a printed challan that nobody had chosen to put
        // there — so the printed line stays blank until somebody fills it in.
        $preparedBy = $name($order['prepared_by_user_id'] ?? 0);

        // Shown on screen only, as a suggestion for the picker — never printed.
        $designerHint = DB::val(
            'SELECT u.name FROM `' . tbl('order_items') . '` oi
             JOIN `' . tbl('users') . '` u ON u.id = oi.assigned_designer_id
             WHERE oi.order_id = ? ORDER BY oi.sort_order, oi.id LIMIT 1',
            [$orderId]
        ) ?: null;

        // The advance is the money taken up front, so that is the receipt this names.
        $advance = DB::get(
            'SELECT p.amount, u.name FROM `' . tbl('payments') . '` p
             LEFT JOIN `' . tbl('users') . "` u ON u.id = p.received_by_user_id
             WHERE p.order_id = ? AND p.deleted_at IS NULL AND p.type = 'advance'
             ORDER BY p.paid_at LIMIT 1",
            [$orderId]
        );

        return [
            'order_by' => $name($order['taken_by_user_id'] ?? 0),
            'accepted_by' => $name($order['accepted_by_user_id'] ?? 0),
            'prepared_by' => $preparedBy,
            'designer_hint' => $designerHint,
            'prepaid_by' => $advance['name'] ?? null,
            'advance' => (float)($advance['amount'] ?? 0),
        ];
    }

    /**
     * Send the user back to the New Order form with everything they typed still there.
     *
     * A whole order can take minutes to write up. Losing it to a missing mobile number and
     * an empty form is the worst possible outcome, so nothing is ever thrown away — the
     * form comes back filled in, with the reason at the top.
     */
    private function backToCreate(string $message): never
    {
        // Files are the one thing a browser will not hand back, so say so rather than
        // letting them be quietly dropped.
        $hadFiles = !empty(array_filter((array)($_FILES['reference_files']['name'] ?? [])));
        flash('danger', $message . ($hadFiles ? ' Your details are still here — please pick the reference files again.' : ''));
        keep_old($_POST);
        redirect(admin_url('orders/create'));
    }

    public function show(string $id): void
    {
        Acl::require('order.view');
        $order = $this->findOrder((int)$id);
        $items = DB::all(
            'SELECT oi.*, u.name AS designer_name FROM `' . tbl('order_items') . '` oi
             LEFT JOIN `' . tbl('users') . '` u ON u.id = oi.assigned_designer_id
             WHERE oi.order_id = ? ORDER BY oi.sort_order, oi.id',
            [(int)$id]
        );
        foreach ($items as &$item) {
            $item['proofs'] = DB::all(
                'SELECT dp.*, (SELECT COUNT(*) FROM `' . tbl('proof_feedback') . '` pf WHERE pf.proof_id = dp.id) AS feedback_count
                 FROM `' . tbl('design_proofs') . '` dp WHERE dp.order_item_id = ? ORDER BY dp.version DESC',
                [(int)$item['id']]
            );
        }
        unset($item);
        $payments = DB::all(
            'SELECT p.*, u.name AS received_by FROM `' . tbl('payments') . '` p
             LEFT JOIN `' . tbl('users') . '` u ON u.id = p.received_by_user_id
             WHERE p.order_id = ? AND p.deleted_at IS NULL ORDER BY p.paid_at',
            [(int)$id]
        );
        $history = DB::all(
            'SELECT h.*, u.name AS by_user FROM `' . tbl('order_status_history') . '` h
             LEFT JOIN `' . tbl('users') . '` u ON u.id = h.changed_by_user_id
             WHERE h.order_id = ? ORDER BY h.created_at DESC, h.id DESC LIMIT 100',
            [(int)$id]
        );
        $attachments = DB::all('SELECT * FROM `' . tbl('order_attachments') . '` WHERE order_id = ?', [(int)$id]);
        $customer = DB::get('SELECT * FROM `' . tbl('customers') . '` WHERE id = ?', [(int)$order['customer_id']]);
        // Which person at that customer handed this order over.
        $contact = !empty($order['contact_id'])
            ? \App\Models\CustomerBook::contact((int)$order['contact_id']) : null;
        $branch = DB::get('SELECT * FROM `' . tbl('branches') . '` WHERE id = ?', [(int)$order['branch_id']]);
        $designers = Designers::all();
        // Who owns this order end to end.
        $people = [
            'taken_by' => $order['taken_by_user_id']
                ? DB::val('SELECT name FROM `' . tbl('users') . '` WHERE id = ?', [(int)$order['taken_by_user_id']]) : null,
            'accepted_by' => !empty($order['accepted_by_user_id'])
                ? DB::val('SELECT name FROM `' . tbl('users') . '` WHERE id = ?', [(int)$order['accepted_by_user_id']]) : null,
            'designers' => array_column(DB::all(
                'SELECT DISTINCT u.name FROM `' . tbl('order_items') . '` oi
                 JOIN `' . tbl('users') . '` u ON u.id = oi.assigned_designer_id
                 WHERE oi.order_id = ? ORDER BY u.name',
                [(int)$id]
            ), 'name'),
        ];
        $credits = $this->orderCredits((int)$id, $order);
        $this->render('orders/show', compact('order', 'items', 'payments', 'history', 'attachments', 'customer', 'contact', 'branch', 'designers', 'people', 'credits'));
    }

    /**
     * The whole order in one small card, for hovering over a row in the list.
     *
     * The list shows a customer, a number and a status. None of that answers the question
     * the counter actually has in front of a ringing phone — what is in this order, where
     * has each piece reached, who has it, what is paid, and what is somebody supposed to
     * do about it. Opening the order answers all of that and loses your place in the list.
     *
     * So: one request per row, only when a row is pointed at, and the browser keeps what
     * it has already fetched. Nothing is written here and nothing is changed.
     */
    public function peek(string $id): void
    {
        Acl::require('order.view');
        $order = $this->findOrder((int)$id);

        $items = DB::all(
            'SELECT oi.*, u.name AS designer_name, pu.name AS production_name,
                    -- The newest proof on this line, which is the one that matters: what
                    -- was sent, when, and what the customer did with it.
                    (SELECT dp.status FROM `' . tbl('design_proofs') . '` dp
                      WHERE dp.order_item_id = oi.id ORDER BY dp.version DESC LIMIT 1) AS proof_status,
                    (SELECT dp.sent_at FROM `' . tbl('design_proofs') . '` dp
                      WHERE dp.order_item_id = oi.id ORDER BY dp.version DESC LIMIT 1) AS proof_sent_at,
                    (SELECT dp.version FROM `' . tbl('design_proofs') . '` dp
                      WHERE dp.order_item_id = oi.id ORDER BY dp.version DESC LIMIT 1) AS proof_version
               FROM `' . tbl('order_items') . '` oi
               LEFT JOIN `' . tbl('users') . '` u  ON u.id  = oi.assigned_designer_id
               LEFT JOIN `' . tbl('users') . '` pu ON pu.id = oi.assigned_production_id
              WHERE oi.order_id = ? ORDER BY oi.sort_order, oi.id',
            [(int)$id]
        );

        $customer = DB::get(
            'SELECT name, phone, city, gstin FROM `' . tbl('customers') . '` WHERE id = ?',
            [(int)$order['customer_id']]
        ) ?: [];
        $branchName = (string)DB::val('SELECT name FROM `' . tbl('branches') . '` WHERE id = ?', [(int)$order['branch_id']]);

        // Who has touched it, as names rather than ids.
        $who = [
            'taken_by' => !empty($order['taken_by_user_id'])
                ? (string)DB::val('SELECT name FROM `' . tbl('users') . '` WHERE id = ?', [(int)$order['taken_by_user_id']]) : '',
            'accepted_by' => !empty($order['accepted_by_user_id'])
                ? (string)DB::val('SELECT name FROM `' . tbl('users') . '` WHERE id = ?', [(int)$order['accepted_by_user_id']]) : '',
        ];

        $lastPayment = DB::get(
            'SELECT amount, mode, paid_at FROM `' . tbl('payments') . '`
              WHERE order_id = ? AND deleted_at IS NULL ORDER BY paid_at DESC, id DESC LIMIT 1',
            [(int)$id]
        );

        $todo = NextAction::forOrder($order, $items);

        // A fragment, not a page: no layout, and never cached, because a status can change
        // in the next second and a stale card is worse than no card.
        header('Cache-Control: no-store');
        View::render('orders/_peek', [
            'order' => $order,
            'items' => $items,
            'customer' => $customer,
            'branchName' => $branchName,
            'who' => $who,
            'lastPayment' => $lastPayment,
            'todo' => $todo,
            'user' => $this->user,
        ], null);
    }

    public function edit(string $id): void
    {
        Acl::require('order.edit');
        $order = $this->findOrder((int)$id);
        if (in_array($order['status'], ['delivered', 'completed', 'cancelled'], true)) {
            flash('danger', 'Delivered, completed or cancelled orders cannot be edited.');
            redirect(admin_url('orders/' . $id));
        }
        $customer = DB::get('SELECT * FROM `' . tbl('customers') . '` WHERE id = ?', [(int)$order['customer_id']]);
        // Each line carries its category (matched via its catalogue item, else by the snapshot
        // name) so the editor knows whether to show foot x foot fields.
        // oi.calc_mode is the line's own — a light board mixes sq.ft and per-piece lines in
        // one category, so it must not be re-derived from the category here.
        $items = DB::all(
            'SELECT oi.*, COALESCE(ci.id, cn.id) AS category_id
             FROM `' . tbl('order_items') . '` oi
             LEFT JOIN `' . tbl('items') . '` i ON i.id = oi.item_id
             LEFT JOIN `' . tbl('categories') . '` ci ON ci.id = i.category_id
             LEFT JOIN `' . tbl('categories') . '` cn ON cn.name = oi.category_name_snapshot
             WHERE oi.order_id = ? ORDER BY oi.sort_order, oi.id',
            [(int)$order['id']]
        );
        $categories = DB::all('SELECT * FROM `' . tbl('categories') . '` WHERE is_active = 1 ORDER BY sort_order, name');
        $designers = Designers::all();
        $staff = DB::all('SELECT id, name FROM `' . tbl('users') . '` WHERE is_active = 1 AND deleted_at IS NULL ORDER BY name');
        $nameSuggestions = array_column(DB::all(
            'SELECT DISTINCT item_name_snapshot AS n FROM `' . tbl('order_items') . '` ORDER BY n LIMIT 400'
        ), 'n');
        // Reference files already on the order, so they can be seen and removed from here.
        $attachments = DB::all(
            'SELECT * FROM `' . tbl('order_attachments') . '` WHERE order_id = ? ORDER BY id',
            [(int)$order['id']]
        );
        $this->render('orders/edit', compact('order', 'customer', 'items', 'categories', 'designers', 'staff', 'nameSuggestions', 'attachments'));
    }

    /** Order-level fields plus per-item price/qty edits (discount, delivery, notes, priority, due date, line rates). */
    public function update(string $id): void
    {
        Acl::require('order.edit');
        $order = $this->findOrder((int)$id);
        if (in_array($order['status'], ['delivered', 'completed', 'cancelled'], true)) {
            flash('danger', 'Delivered, completed or cancelled orders cannot be edited.');
            redirect(admin_url('orders/' . $id));
        }

        // Full item reconciliation: add / edit / remove lines in one shot.
        $itemsRaw = json_decode((string)($_POST['items_json'] ?? '[]'), true);
        if (!is_array($itemsRaw) || count($itemsRaw) === 0) {
            flash('danger', 'An order must keep at least one item. Add an item before saving.');
            keep_old($_POST);
            redirect(admin_url('orders/' . $id . '/edit'));
        }
        try {
            OrderService::syncOrderItems((int)$id, $itemsRaw, (int)$this->user['id']);
        } catch (\Throwable $e) {
            flash('danger', e(friendly_db_error($e)));
            keep_old($_POST);
            redirect(admin_url('orders/' . $id . '/edit'));
        }

        // Job number can be re-typed at any time; it just has to stay unique.
        try {
            $jobNo = $this->applyJobNo($order, (string)($_POST['job_no'] ?? ''));
        } catch (\Throwable $e) {
            flash('danger', e($e->getMessage()));
            keep_old($_POST);
            redirect(admin_url('orders/' . $id . '/edit'));
        }

        DB::update('orders', [
            'job_no' => $jobNo,
            'order_date' => !empty($_POST['order_date'])
                ? date('Y-m-d H:i:s', (int)strtotime((string)$_POST['order_date']))
                : $order['order_date'],
            'priority' => in_array($_POST['priority'] ?? '', ['normal', 'urgent', 'rush'], true) ? $_POST['priority'] : $order['priority'],
            'due_date' => !empty($_POST['due_date']) ? date('Y-m-d H:i:s', (int)strtotime((string)$_POST['due_date'])) : $order['due_date'],
            'discount_type' => null, // no discount in this workflow
            'discount_value' => 0,
            'accepted_by_user_id' => !empty($_POST['accepted_by_user_id'])
                ? (int)$_POST['accepted_by_user_id'] : ($order['accepted_by_user_id'] ?? null),
            'delivery_charge' => (float)($_POST['delivery_charge'] ?? 0),
            'delivery_type' => ($_POST['delivery_type'] ?? '') === 'delivery' ? 'delivery' : 'pickup',
            'delivery_address' => $_POST['delivery_address'] ?? null,
            'customer_note' => $_POST['customer_note'] ?? null,
            'internal_note' => $_POST['internal_note'] ?? null,
            'updated_at' => now(),
        ], ['id' => (int)$id]);
        OrderService::recalcTotals((int)$id);
        OrderService::recalcPayments((int)$id);

        // Reference files can be added or dropped whenever the order is edited.
        $removed = $this->removeReferenceFiles((int)$id, (array)($_POST['remove_attachments'] ?? []));
        $added = $this->storeReferenceFiles((int)$id);

        Logger::activity('order', 'update', 'order', (int)$id, 'Order ' . $order['job_no'] . ' updated');
        $note = 'Order updated.';
        if ($added) {
            $note .= ' ' . $added . ' file(s) attached.';
        }
        if ($removed) {
            $note .= ' ' . $removed . ' file(s) removed.';
        }
        flash('success', $note);
        redirect(admin_url('orders/' . $id));
    }

    public function cancel(string $id): void
    {
        Acl::require('order.cancel');
        $order = $this->findOrder((int)$id);
        $result = OrderService::cancelOrder((int)$id, (string)($_POST['reason'] ?? ''), (int)$this->user['id']);
        flash($result['ok'] ? 'success' : 'danger', $result['ok'] ? 'Order ' . $order['job_no'] . ' cancelled.' : $result['error']);
        redirect(admin_url('orders/' . $id));
    }

    /** Hard(soft)-delete an order — Super Admin only. Reverses payments/balances via soft delete. */
    public function delete(string $id): void
    {
        if ($this->user['role_slug'] !== 'super_admin') {
            abort(403, 'Only the Super Admin can delete orders.');
        }
        Acl::require('order.delete');
        $order = $this->findOrder((int)$id);
        DB::update('orders', ['deleted_at' => now()], ['id' => (int)$id]);
        DB::run('UPDATE `' . tbl('payments') . '` SET deleted_at = ? WHERE order_id = ? AND deleted_at IS NULL', [now(), (int)$id]);
        // The number goes back in the pot — the shop writes its own and reuses them.
        OrderService::releaseJobNo([(int)$id]);
        Logger::activity('order', 'delete', 'order', (int)$id, 'Deleted order ' . $order['job_no'] . ' (soft)');
        flash('success', 'Order ' . $order['job_no'] . ' deleted.');
        redirect(admin_url('orders'));
    }

    /**
     * Delete the ticked orders in one go.
     *
     * Same rules as deleting one: Super Admin only, and the row is marked deleted rather
     * than wiped, so a mistaken sweep can still be undone in the database. Each one is
     * logged by name, because "25 orders vanished" is not an answer anybody can work with
     * later.
     */
    public function bulkDelete(): void
    {
        if ($this->user['role_slug'] !== 'super_admin') {
            abort(403, 'Only the Super Admin can delete orders.');
        }
        Acl::require('order.delete');
        $back = safe_back($_POST['back'] ?? '', admin_url('orders'));

        $ids = array_values(array_filter(array_map(
            'intval',
            preg_split('/[^0-9]+/', (string)($_POST['ids'] ?? '')) ?: []
        )));
        $ids = array_slice(array_unique($ids), 0, 500);
        if (!$ids) {
            flash('info', 'Nothing was ticked, so nothing was deleted.');
            redirect($back);
        }

        $orders = DB::all(
            'SELECT id, job_no FROM `' . tbl('orders') . '`
             WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') AND deleted_at IS NULL',
            $ids
        );
        if (!$orders) {
            flash('info', 'Those orders are already gone.');
            redirect($back);
        }

        $live = array_column($orders, 'id');
        $marks = implode(',', array_fill(0, count($live), '?'));
        DB::transaction(function () use ($live, $marks) {
            $now = now();
            DB::run('UPDATE `' . tbl('orders') . "` SET deleted_at = ? WHERE id IN ($marks)", [$now, ...$live]);
            DB::run('UPDATE `' . tbl('payments') . "` SET deleted_at = ?
                     WHERE order_id IN ($marks) AND deleted_at IS NULL", [$now, ...$live]);
            OrderService::releaseJobNo($live);
        });
        foreach ($orders as $o) {
            Logger::activity('order', 'delete', 'order', (int)$o['id'],
                'Deleted order ' . $o['job_no'] . ' (soft, part of a bulk delete of ' . count($orders) . ')');
        }

        $n = count($orders);
        flash('success', $n . ' ' . ($n === 1 ? 'order' : 'orders') . ' deleted.');
        redirect($back);
    }

    public function confirmPublic(string $id): void
    {
        Acl::require('order.edit');
        $order = $this->findOrder((int)$id);
        DB::update('orders', ['needs_review' => 0, 'updated_at' => now()], ['id' => (int)$id]);
        Logger::activity('order', 'confirm_public', 'order', (int)$id, 'Public order ' . $order['job_no'] . ' confirmed');
        flash('success', 'Order confirmed and released to production flow.');
        redirect(admin_url('orders/' . $id));
    }

    public function itemStatus(string $id): void
    {
        Acl::require('order.change_status');
        $item = DB::get('SELECT * FROM `' . tbl('order_items') . '` WHERE id = ?', [(int)$id]);
        if (!$item) {
            abort(404, 'Job item not found.');
        }
        $order = $this->findOrder((int)$item['order_id']);
        $to = (string)($_POST['status'] ?? '');
        $note = trim((string)($_POST['note'] ?? ''));
        // "Customer approved in person" — only staff who hold the override permission may skip
        // the online proof approval (e.g. the customer OK'd the design across the counter).
        $override = !empty($_POST['approval_override']) && Acl::can('order.override_approval');
        $result = OrderService::changeItemStatus((int)$id, $to, (int)$this->user['id'], $note, false, $this->isManager(), $override);
        if ($result['ok']) {
            Logger::activity('order', 'status', 'order_item', (int)$id,
                $order['job_no'] . ': ' . $item['status'] . ' → ' . $to . ($note !== '' ? " ($note)" : ''));
        }
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
            json_response($result, $result['ok'] ? 200 : 422);
        }
        flash($result['ok'] ? 'success' : 'danger', $result['ok'] ? 'Status updated to ' . Status::label($to) . '.' : $result['error']);
        redirect(admin_url('orders/' . $item['order_id']));
    }

    /** Quick status change straight from the orders list — applies to every live job in the order. */
    public function orderStatus(string $id): void
    {
        Acl::require('order.change_status');
        $order = $this->findOrder((int)$id);
        // Return to the list the user came from, but never follow an off-site URL.
        $back = safe_back($_POST['back'] ?? '', admin_url('orders'));
        $to = (string)($_POST['status'] ?? '');
        if ($to === '' || $to === (string)$order['status']) {
            redirect($back);
        }
        $note = trim((string)($_POST['note'] ?? ''));
        $override = !empty($_POST['approval_override']) && Acl::can('order.override_approval');
        // On a live order, a line cancelled on purpose stays cancelled. But when the WHOLE
        // order is cancelled, picking a stage brings all of it back — otherwise a cancelled
        // order would be a dead end with no way out from the list.
        $orderCancelled = (int)$order['is_cancelled'] === 1 || $order['status'] === 'cancelled';
        $items = DB::all(
            'SELECT id FROM `' . tbl('order_items') . '` WHERE order_id = ?'
            . ($orderCancelled ? '' : " AND status <> 'cancelled'") . ' ORDER BY sort_order, id',
            [(int)$id]
        );

        $done = 0;
        $already = 0;
        $reasons = [];
        foreach ($items as $item) {
            $result = OrderService::changeItemStatus(
                (int)$item['id'], $to, (int)$this->user['id'], $note, false, $this->isManager(), $override
            );
            if ($result['ok']) {
                $done++;
            } elseif (str_starts_with((string)($result['error'] ?? ''), 'Status is already')) {
                $already++;
            } else {
                $reasons[(string)($result['error'] ?? 'Could not update.')] = true;
            }
        }

        if ($done > 0) {
            Logger::activity('order', 'status', 'order', (int)$id,
                $order['job_no'] . ': ' . $done . ' job(s) → ' . $to . ' (from the orders list)');
            flash($reasons ? 'warning' : 'success',
                $order['job_no'] . ' moved to ' . Status::label($to) . ' (' . $done . ' job' . ($done === 1 ? '' : 's') . ').'
                . ($reasons ? ' Not everything moved: ' . implode(' ', array_keys($reasons)) : ''));
        } elseif ($already > 0 && !$reasons) {
            flash('info', $order['job_no'] . ' is already at ' . Status::label($to) . '.');
        } else {
            flash('danger', $reasons ? implode(' ', array_keys($reasons)) : 'Nothing to update on this order.');
        }
        redirect($back);
    }

    public function assignDesigner(string $id): void
    {
        Acl::require('order.assign');
        $item = DB::get('SELECT * FROM `' . tbl('order_items') . '` WHERE id = ?', [(int)$id]);
        if (!$item) {
            abort(404, 'Job item not found.');
        }
        $this->findOrder((int)$item['order_id']); // branch check
        $designerId = (int)($_POST['designer_id'] ?? 0);

        // Picking the blank option means "take it off him" — the job goes back on the
        // shared board for somebody else, which is as normal as handing it out.
        if ($designerId === 0) {
            if ($item['assigned_designer_id'] === null) {
                flash('info', 'Nobody was holding that job anyway.');
                redirect(admin_url('orders/' . $item['order_id']));
            }
            // Reaching here needed order.assign, so this is a manager taking it back —
            // allowed even when a proof has already gone out.
            $result = OrderService::releaseDesign((int)$id, (int)$this->user['id'], true);
            flash($result['ok'] ? 'success' : 'danger',
                $result['ok'] ? 'Taken off — the job is back on the board.' : $result['error']);
            redirect(admin_url('orders/' . $item['order_id']));
        }

        $result = OrderService::assignDesigner((int)$id, $designerId, (int)$this->user['id']);
        flash($result['ok'] ? 'success' : 'danger', $result['ok'] ? 'Designer assigned.' : $result['error']);
        redirect(admin_url('orders/' . $item['order_id']));
    }

    public function jobCard(string $id): void
    {
        Acl::require('order.view');
        $order = $this->findOrder((int)$id);
        $items = DB::all('SELECT * FROM `' . tbl('order_items') . '` WHERE order_id = ? ORDER BY sort_order', [(int)$id]);
        $customer = DB::get('SELECT * FROM `' . tbl('customers') . '` WHERE id = ?', [(int)$order['customer_id']]);
        $branch = DB::get('SELECT * FROM `' . tbl('branches') . '` WHERE id = ?', [(int)$order['branch_id']]);
        $format = ($_GET['format'] ?? 'a5') === 'thermal' ? 'thermal' : 'a5';
        $credits = $this->orderCredits((int)$id, $order);
        $contact = !empty($order['contact_id'])
            ? \App\Models\CustomerBook::contact((int)$order['contact_id']) : null;
        \App\Core\View::render(
            'orders/job_card',
            compact('order', 'items', 'customer', 'branch', 'format', 'credits', 'contact'),
            'layouts/print'
        );
    }

    /** Quick action: send tracking link or a custom text to the customer. */
    /**
     * Send the job card to the customer on WhatsApp.
     *
     * The printed card is the only thing that states exactly what was agreed — the sizes,
     * the rates, what each line comes to, what is paid and what is left. Until now a
     * customer saw it only if they were standing at the counter, and the confirmation
     * message they got listed names and a total, which is nothing to check against. Every
     * row at delivery about "I said four by six" starts in that gap.
     *
     * Sent on demand rather than automatically: a card is worth sending once the rates are
     * settled, and an order often gets a line added in the first ten minutes.
     */
    public function sendJobCard(string $id): void
    {
        Acl::require('order.view');
        $order = $this->findOrder((int)$id);
        $customer = DB::get('SELECT name, phone FROM `' . tbl('customers') . '` WHERE id = ?', [(int)$order['customer_id']]);
        $back = safe_back($_POST['back'] ?? '', admin_url('orders/' . (int)$order['id']));

        if (!Whatsapp::enabled()) {
            flash('danger', 'WhatsApp sending is switched off — turn it on under Settings → WhatsApp.');
            redirect($back);
        }
        if (!normalize_phone((string)($customer['phone'] ?? ''))) {
            flash('danger', 'This customer has no usable mobile number, so nothing can be sent.');
            redirect($back);
        }

        $ids = WaEvents::jobCard($order);

        if (!$ids) {
            // Nothing queued means the template is off or has no recipient — say which,
            // because "nothing happened" is the least useful thing a screen can do.
            $tpl = DB::get('SELECT is_active FROM `' . tbl('whatsapp_templates') . '` WHERE code = ?', ['job_card_customer']);
            flash('danger', $tpl === null
                ? 'The "Job card to customer" message is missing from WhatsApp → Templates.'
                : ((int)$tpl['is_active'] === 0
                    ? 'The "Job card to customer" message is switched off — turn it on under WhatsApp → Templates.'
                    : 'Could not prepare the job card. Check Settings → WhatsApp for the reason.'));
            redirect($back);
        }

        // Send it here and now rather than leaving it to the queue worker. Somebody has
        // pressed a button and is watching the customer's phone: "queued" is not an answer
        // to "did it go", and reporting success for something merely written to a table is
        // how a shop ends up believing messages are going out when they are not.
        $r = Whatsapp::sendQueued($ids);

        if ($r['sent'] > 0) {
            Logger::activity('order', 'job_card_whatsapp', 'order', (int)$order['id'],
                'Job card sent to ' . $customer['name'] . ' on WhatsApp');
            // "Accepted" and "arrived" are not the same thing, and saying so is the
            // difference between a shop that trusts this screen and one that does not:
            // the server can take a message and WhatsApp still not deliver it, usually
            // because the linked phone has dropped off.
            flash('success', 'Job card for ' . e((string)$customer['name'])
                . ' accepted by WhatsApp for ' . e((string)$customer['phone']) . '.'
                . ' <span class="small">If it does not arrive, the linked phone has probably gone offline — '
                . '<a href="' . e(admin_url('whatsapp/settings')) . '">check the WhatsApp status</a>.</span>');
        } else {
            // The API's own words, which are the only thing that identifies the problem.
            $why = $r['errors'] ? mb_substr((string)$r['errors'][0], 0, 500) : 'No reason was given.';
            Logger::activity('order', 'job_card_whatsapp', 'order', (int)$order['id'],
                'Job card to ' . $customer['name'] . ' FAILED — ' . $why);
            flash('danger',
                'WhatsApp would not take the job card for ' . e((string)$customer['phone']) . '.<br>'
                . '<code class="small">' . e($why) . '</code><br>'
                . '<span class="small">It is still in the queue and will be retried. '
                . '<a href="' . e(admin_url('whatsapp/settings')) . '">Check the WhatsApp status</a>.</span>');
        }
        redirect($back);
    }

    public function sendWhatsapp(string $id): void
    {
        Acl::require('order.view');
        $order = $this->findOrder((int)$id);
        $customer = DB::get('SELECT * FROM `' . tbl('customers') . '` WHERE id = ?', [(int)$order['customer_id']]);
        $text = trim((string)($_POST['message'] ?? ''));
        if ($text === '') {
            $data = WaEvents::orderData($order);
            $text = "Namaste {$data['customer_name']} 🙏\nJob *{$order['job_no']}* — track your order here:\n{$data['tracking_link']}\n{$data['business_name']}";
        }
        $queued = Whatsapp::queueRaw((string)$customer['phone'], $text, null, null, 'manual', 'order', (int)$order['id'], 3);
        if (!$queued) {
            flash('danger', 'Could not queue — check the customer number.');
            redirect(admin_url('orders/' . $id));
        }
        // Send it now and report what happened, for the same reason as the job card: the
        // person who pressed this is about to look at the customer's phone.
        $r = Whatsapp::sendQueued([$queued]);
        if ($r['sent'] > 0) {
            flash('success', 'Tracking link sent to ' . e((string)$customer['phone']) . '.');
        } else {
            $why = $r['errors'] ? mb_substr((string)$r['errors'][0], 0, 500) : 'No reason was given.';
            flash('danger', 'WhatsApp would not take it.<br><code class="small">' . e($why) . '</code>'
                . '<br><span class="small">Still queued and will be retried. '
                . '<a href="' . e(admin_url('whatsapp/settings')) . '">Check the WhatsApp status</a>.</span>');
        }
        redirect(admin_url('orders/' . $id));
    }

    /**
     * Save any reference files sent with the form. Accepts one or many under
     * reference_files[], plus the legacy per-item item_file_{index} inputs.
     * @return int how many were stored
     */
    private function storeReferenceFiles(int $orderId): int
    {
        $saved = 0;
        $save = function (array $file, ?int $itemId) use ($orderId, &$saved): void {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                return;
            }
            $stored = Uploader::store($file, 'artwork/' . date('Y/m'), Uploader::ARTWORK);
            if (!$stored['ok']) {
                flash('warning', 'Could not attach ' . ($file['name'] ?? 'a file') . ': ' . ($stored['error'] ?? 'rejected'));
                return;
            }
            DB::insert('order_attachments', [
                'order_id' => $orderId,
                'order_item_id' => $itemId,
                'file_path' => $stored['path'],
                'original_name' => $stored['original'],
                'mime' => $stored['mime'],
                'size_bytes' => $stored['size'],
                'kind' => 'customer_artwork',
                'uploaded_by' => (int)$this->user['id'],
                'created_at' => now(),
            ]);
            $saved++;
        };

        // Multiple files under one input arrive as parallel arrays.
        if (!empty($_FILES['reference_files']) && is_array($_FILES['reference_files']['name'] ?? null)) {
            $f = $_FILES['reference_files'];
            foreach (array_keys($f['name']) as $i) {
                $save([
                    'name' => $f['name'][$i], 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i],
                    'error' => $f['error'][$i], 'size' => $f['size'][$i],
                ], null);
            }
        }
        // Legacy per-item inputs (public site / older forms).
        foreach (array_keys($_FILES) as $key) {
            if (preg_match('/^item_file_(\d+)$/', (string)$key, $m)) {
                $row = DB::get(
                    'SELECT id FROM `' . tbl('order_items') . '` WHERE order_id = ? AND sort_order = ?',
                    [$orderId, (int)$m[1]]
                );
                $save($_FILES[$key], isset($row['id']) ? (int)$row['id'] : null);
            }
        }
        return $saved;
    }

    /**
     * Delete attachments the editor ticked off. Scoped to this order, so an id from another
     * order cannot be posted in, and the file on disk goes with the row.
     *
     * @param array<int|string> $ids
     * @return int how many were removed
     */
    private function removeReferenceFiles(int $orderId, array $ids): int
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return 0;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = DB::all(
            'SELECT id, file_path FROM `' . tbl('order_attachments') . "` WHERE order_id = ? AND id IN ($in)",
            array_merge([$orderId], $ids)
        );
        $gone = 0;
        foreach ($rows as $row) {
            $path = BASE_PATH . '/uploads/' . ltrim((string)$row['file_path'], '/');
            if (is_file($path)) {
                @unlink($path);
            }
            DB::run('DELETE FROM `' . tbl('order_attachments') . '` WHERE id = ?', [(int)$row['id']]);
            $gone++;
        }
        if ($gone) {
            Logger::activity('order', 'attachment', 'order', $orderId, "Removed $gone reference file(s)");
        }
        return $gone;
    }

    private function findOrder(int $id): array
    {
        $order = DB::get('SELECT * FROM `' . tbl('orders') . '` WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$order) {
            abort(404, 'Order not found.');
        }
        return $order;   // single shop — nothing to scope an order to
    }
}

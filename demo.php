<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Public demo site of the CodeLab plugins (codelab.tsp.edu.rs).
 *
 * Put this file and codelab-demo.mbz / codelab-demo-sr.mbz in the Moodle folder, next to config.php (not in public/,
 * so the web cannot run it), and run it from the command line or a cron job:
 *   php demo.php setup   once: site settings, language packs, demo accounts, the demo course
 *   php demo.php reset   every night: the demo course from the backup again (posts, attempts and changes are gone)
 *
 * @copyright  2026 Boban Blagojević
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
if (file_exists(__DIR__ . '/config.php')) {
    require(__DIR__ . '/config.php');
} else if (file_exists(dirname(__DIR__) . '/config.php')) {
    require(dirname(__DIR__) . '/config.php');
} else {
    require('config.php');
}
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->libdir . '/filterlib.php');
require_once($CFG->libdir . '/enrollib.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

const DEMO_SHORTNAME = 'CODELAB-DEMO';
const DEMO_PASSWORD = 'Demo-2026';
const DEMO_USERS = [
    'teacher' => ['firstname' => 'Demo', 'lastname' => 'Teacher', 'role' => 'editingteacher'],
    'student' => ['firstname' => 'Demo', 'lastname' => 'Student', 'role' => 'student'],
];

const DEMO_SUMMARIES = [
    'en' => 'Interactive coding and debugging directly in Moodle with CodeLab. Write, run, and step-debug Python, JavaScript, C, C++, Java, PHP, SQL, and HTML/CSS with instant browser output, interactive step debugger, and autograded coding quizzes.',
    'sr' => 'Interaktivno programiranje i otklanjanje grešaka u Moodle-u uz CodeLab. Pišite, pokrećite i koračno debagirajte Python, JavaScript, C, C++, Java, PHP, SQL i HTML/CSS uz trenutni izlaz, vizuelni debager i automatski ocenjivane zadatke.',
];

const DEMO_CARDS = [
    'en' => 'cards/card-en.png',
    'sr' => 'cards/card-sr.png',
];

$command = $argv[1] ?? '';
if (!in_array($command, ['setup', 'reset'], true)) {
    fwrite(STDERR, "Usage: php demo.php setup|reset\n");
    exit(1);
}
\core\session\manager::set_user(get_admin());

// Settings and CSS are always updated so design refinements apply on reset too.
demo_settings();
if ($command === 'setup') {
    demo_languages();
}

$en_mbz = __DIR__ . '/codelab-demo.mbz';
if (!is_readable($en_mbz)) {
    throw new moodle_exception('generalexceptionmessage', 'error', '', "Missing {$en_mbz}");
}
$en_id = demo_restore_course('CODELAB-DEMO', 'CodeLab: demo (English)', $en_mbz);
demo_users($en_id);
demo_set_course_overview($en_id, DEMO_SUMMARIES['en'], DEMO_CARDS['en']);

$sr_mbz = __DIR__ . '/codelab-demo-sr.mbz';
$sr_id = null;
if (is_readable($sr_mbz)) {
    $sr_id = demo_restore_course('CODELAB-DEMO-SR', 'CodeLab: demo (srpski)', $sr_mbz);
    demo_users($sr_id);
    demo_set_course_overview($sr_id, DEMO_SUMMARIES['sr'], DEMO_CARDS['sr']);
}

// Cross-link banners and front page
if ($sr_id !== null) {
    demo_ensure_admin_guide($en_id, 'en');
    demo_ensure_admin_guide($sr_id, 'sr');
    demo_ensure_er_examples($en_id, 'en');
    demo_ensure_er_examples($sr_id, 'sr');
    demo_section_banner($en_id, $sr_id, 'en');
    demo_section_banner($sr_id, $en_id, 'sr');
    demo_frontpage($en_id, $sr_id);
} else {
    demo_ensure_admin_guide($en_id, 'en');
    demo_ensure_er_examples($en_id, 'en');
    demo_section_banner_single($en_id);
    demo_frontpage_single($en_id);
}

purge_all_caches();
foreach (['jobeapikey' => 'Jobe API key', 'runnersecret' => 'Secret of the interactive server'] as $name => $label) {
    if (!get_config('tiny_codelab', $name)) {
        echo "Still to do: set {$label} in Site administration > Plugins > Text editors > TinyMCE editor > CodeLab\n";
    }
}
echo "Done English: {$CFG->wwwroot}/course/view.php?id={$en_id}\n";
if ($sr_id !== null) {
    echo "Done Serbian: {$CFG->wwwroot}/course/view.php?id={$sr_id}\n";
}

/**
 * Site settings of a public demo: no mail, no sign-up, guest button, all content cleaned, the CodeLab filter on, the
 * Jobe server and the CodeLab runner of TSP, modern custom CSS for theme_boost.
 */
function demo_settings(): void {
    global $CFG;

    $settings = [
        'noemailever' => 1,         // Nothing is ever mailed.
        'registerauth' => '',       // No self registration.
        'guestloginbutton' => 1,    // "Access as a guest" on the login page.
        'forceclean' => 1,          // All content is cleaned, so nobody can put a script on a page.
        'langmenu' => 1,
        'timezone' => 'Europe/Belgrade',
        'maxbytes' => 1048576,
        'messaging' => 0,
        'enableblogs' => 0,
        'enablecourserequests' => 0,
        'defaulthomepage' => 0,
    ];
    foreach ($settings as $name => $value) {
        set_config($name, $value);
    }
    filter_set_global_state('codelab', TEXTFILTER_ON);
    // The video on the front page is a plain YouTube link that the media filter turns into a player.
    filter_set_global_state('mediaplugin', TEXTFILTER_ON);
    \core\plugininfo\media::enable_plugin('youtube', 1);
    if (file_exists($CFG->dirroot . '/filter/algorithm/version.php')) {
        filter_set_global_state('algorithm', TEXTFILTER_ON);
    }
    if (file_exists($CFG->dirroot . '/filter/aisim/version.php')) {
        filter_set_global_state('aisim', TEXTFILTER_ON);
    }
    set_config('jobeserver', 'https://jobe.tsp.edu.rs', 'tiny_codelab');
    set_config('runnerurl', 'wss://runner.tsp.edu.rs', 'tiny_codelab');
    set_config('backend', 'runner', 'tiny_codelab');
    set_config('browserpython', 1, 'tiny_codelab');
    if (class_exists('\tiny_codelab\local\languages')) {
        set_config('languages', implode(',', \tiny_codelab\local\languages::all()), 'tiny_codelab');
    }

    // Ensure none of the 3 subplugins are disabled in TinyMCE
    $disabled = get_config('editor_tiny', 'disabledsubplugins') ?: '';
    if (!empty($disabled)) {
        $parts = array_filter(array_map('trim', explode(',', $disabled)), function($p) {
            return !in_array($p, ['algorithm', 'codelab', 'aisim']);
        });
        set_config('disabledsubplugins', implode(',', $parts), 'editor_tiny');
    }

    // Demo login instructions on login/index.php
    $auth_instructions = <<<'HTML'
<div class="card border-0 shadow-lg rounded-4 p-4 text-start text-white" style="background: rgba(15, 23, 42, 0.92) !important; backdrop-filter: blur(16px); border: 1px solid rgba(255, 255, 255, 0.18) !important; max-width: 440px; margin: 0 auto;">
    <div class="d-flex align-items-center gap-2 mb-3">
        
        <h5 class="fw-bold mb-0 text-white">Instant Demo Access</h5>
    </div>
    <div class="p-3 rounded-3 mb-2" style="background: rgba(255, 255, 255, 0.08); border: 1px solid rgba(255, 255, 255, 0.12);">
        <div class="fw-bold mb-1" style="color: #38bdf8;">Teacher: <code>teacher</code></div>
        <div class="small" style="color: rgba(255, 255, 255, 0.9); line-height: 1.4;">Insert &amp; edit runnable Monaco code in TinyMCE (27 languages), configure test cases, unit tests and auto-grading.</div>
    </div>
    <div class="p-3 rounded-3 mb-3" style="background: rgba(255, 255, 255, 0.08); border: 1px solid rgba(255, 255, 255, 0.12);">
        <div class="fw-bold mb-1" style="color: #fbbf24;">Student: <code>student</code></div>
        <div class="small" style="color: rgba(255, 255, 255, 0.9); line-height: 1.4;">Run 27 languages (including HTML/CSS/JS &amp; SQL) with live stdin, step through C &amp; Python with debugger, solve coding quizzes.</div>
    </div>
    <div class="d-flex align-items-center justify-content-between pt-2 border-top border-white border-opacity-25 small mb-2">
        <span style="color: rgba(255, 255, 255, 0.9);">Password:</span>
        <code style="background: #000000; color: #fde047; padding: 4px 10px; border-radius: 6px; font-weight: bold; font-size: 0.95rem; border: 1px solid rgba(253, 224, 71, 0.4);">Demo-2026</code>
    </div>
    <div class="text-center small mt-2" style="color: rgba(255, 255, 255, 0.75);">
        Or click the <strong>Log in as guest</strong> button below!
    </div>
</div>
HTML;
    set_config('auth_instructions', $auth_instructions);

    // Modern Boost and Moove theme custom CSS
    $customcss = <<<'CSS'
/* Modern Boost & Moove Theme Enhancements for CodeLab Demo */
:root {
    --bs-primary: #2563eb;
    --bs-primary-rgb: 37, 99, 235;
}
body {
    font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
    color: #1e293b;
}
.card {
    border-radius: 14px;
    border: none;
    box-shadow: 0 4px 20px rgba(0,0,0,0.05);
}
.demo-course-card {
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.demo-course-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 14px 30px rgba(0,0,0,0.12) !important;
}
.badge {
    font-weight: 600;
    letter-spacing: 0.02em;
}
pre, code, kbd, samp {
    font-family: 'Fira Code', Consolas, 'Courier New', monospace;
}
.navbar-bootswatch, .navbar-light {
    box-shadow: 0 1px 4px rgba(0,0,0,0.06);
}
#page-footer {
    background: #0f172a;
    color: #94a3b8;
    padding-top: 2rem;
    padding-bottom: 2rem;
}
#page-footer a {
    color: #38bdf8;
}

/* Center login instructions card in Moove theme */
body.pagelayout-login .login-layout-left-content {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1.5rem;
}
body.pagelayout-login .login-layout-left-content .card {
    max-width: 460px;
    width: 100%;
}
CSS;
    set_config('customcss', $customcss, 'theme_boost');
    set_config('scss', $customcss, 'theme_moove');
    set_config('theme', 'moove');

    // The shared demo accounts cannot change their password, profile or private files.
    $userrole = get_archetype_roles('user');
    $userrole = reset($userrole);
    $system = context_system::instance();
    foreach (['moodle/user:changeownpassword', 'moodle/user:editownprofile', 'moodle/user:manageownfiles'] as $cap) {
        assign_capability($cap, CAP_PROHIBIT, $userrole->id, $system->id, true);
    }

    // Allow guests on the public demo to run programs (C, C++, Java, Python...)
    $guestroles = get_archetype_roles('guest');
    if (!empty($guestroles)) {
        $guestrole = reset($guestroles);
        assign_capability('tiny/codelab:run', CAP_ALLOW, $guestrole->id, $system->id, true);
    }
    echo "settings and custom CSS done\n";
}

/**
 * Ensures a comprehensive CodeLab Runner & Admin Guide page exists in the course.
 */
function demo_ensure_admin_guide(int $courseid, string $lang): void {
    global $DB, $CFG;

    $title = ($lang === 'en')
        ? 'CodeLab Runner & Admin Guide: Interactive Execution'
        : 'Vodič za admine i nastavnike: CodeLab Runner';

    $content = ($lang === 'en')
        ? demo_guide_html_en()
        : demo_guide_html_sr();

    $page = $DB->get_record_select('page', "course = ? AND (name LIKE ? OR name LIKE ?)", [$courseid, '%Guide%', '%Vodič%']);
    if ($page) {
        $page->name = $title;
        $page->content = $content;
        $page->timemodified = time();
        $DB->update_record('page', $page);
        echo "Updated Admin Guide page in course {$courseid} ({$lang})\n";
    }
}

/**
 * Ensures page 21 (SQL ER diagram: visual tables, editing and bidirectional sync) exists in section 1.
 */
function demo_ensure_er_examples(int $courseid, string $lang): void {
    global $DB, $CFG;
    require_once($CFG->dirroot . '/course/modlib.php');

    $title = ($lang === 'en')
        ? '21. SQL ER diagram: visual tables, editing and bidirectional sync'
        : '21. SQL ER dijagram: vizuelne tabele, uređivanje i dvosmerna sinhronizacija';

    $content = ($lang === 'en')
        ? demo_er_html_en()
        : demo_er_html_sr();

    $page = $DB->get_record_select('page', "course = ? AND name LIKE ?", [$courseid, '21. SQL ER%']);
    if ($page) {
        $page->name = $title;
        $page->content = $content;
        $page->timemodified = time();
        $DB->update_record('page', $page);
        echo "Updated ER diagram page in course {$courseid} ({$lang})\n";
        return;
    }

    $moduleid = $DB->get_field('modules', 'id', ['name' => 'page'], MUST_EXIST);
    $course = get_course($courseid);
    $moduleinfo = (object) [
        'modulename' => 'page',
        'module' => $moduleid,
        'course' => $courseid,
        'section' => 1,
        'visible' => 1,
        'visibleoncoursepage' => 1,
        'name' => $title,
        'intro' => '',
        'introformat' => FORMAT_HTML,
        'content' => $content,
        'contentformat' => FORMAT_HTML,
        'display' => 5,
        'printintro' => 0,
        'printlastmodified' => 0,
    ];
    add_moduleinfo($moduleinfo, $course);
    echo "Added ER diagram page in course {$courseid} ({$lang})\n";
}

/**
 * Interactive SQL ER diagram demo page in English.
 */
function demo_er_html_en(): string {
    return <<<'HTML'
<p>CodeLab generates an interactive <strong>ER diagram</strong> directly from SQL tables, supports both <strong>Crow's Foot</strong> and <strong>Chen</strong> notations, highlights live <code>JOIN</code> paths as you write queries, lints schema design issues, and synchronizes diagram edits bidirectionally with SQL code.</p>

<h3>1. Hidden tables, ER diagram and live JOIN highlighting</h3>
<p>Click <strong>Tables</strong> in the toolbar below, then switch to <strong>ER diagram</strong>. The four library tables live in a hidden setup script (marked as locked). Switch between <strong>Crow's Foot</strong> and <strong>Chen</strong>, drag tables, zoom or export to SVG/PNG. Notice how the <code>JOIN</code> edges and columns used in the <code>SELECT</code> query are highlighted automatically — try adding or removing a <code>JOIN</code>!</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erlib001">SELECT b.title, a.name AS author, m.full_name AS borrower, l.loan_date
FROM loan l
JOIN book b ON b.id = l.book_id
JOIN author a ON a.id = b.author_id
JOIN member m ON m.id = l.member_id
ORDER BY l.loan_date;
</pre><pre class="codelab-setup">CREATE TABLE author (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL
);

CREATE TABLE book (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    author_id INT NOT NULL,
    year_published INT,
    FOREIGN KEY (author_id) REFERENCES author (id) ON DELETE CASCADE
);

CREATE TABLE member (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(80) NOT NULL,
    email VARCHAR(120) UNIQUE
);

CREATE TABLE loan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    book_id INT NOT NULL,
    member_id INT NOT NULL,
    loan_date DATE NOT NULL,
    FOREIGN KEY (book_id) REFERENCES book (id) ON DELETE CASCADE,
    FOREIGN KEY (member_id) REFERENCES member (id) ON DELETE CASCADE
);

INSERT INTO author (id, name) VALUES
    (1, 'Ivo Andric'),
    (2, 'Mesa Selimovic');

INSERT INTO book (id, title, author_id, year_published) VALUES
    (1, 'Na Drini cuprija', 1, 1945),
    (2, 'Prokleta avlija', 1, 1954),
    (3, 'Dervis i smrt', 2, 1966);

INSERT INTO member (id, full_name, email) VALUES
    (1, 'Milan Jovanovic', 'milan@example.com'),
    (2, 'Sara Nikolic', 'sara@example.com');

INSERT INTO loan (id, book_id, member_id, loan_date) VALUES
    (1, 1, 1, '2026-10-01'),
    (2, 3, 2, '2026-10-05');
</pre><pre class="codelab-erlayout">author:24,24;member:24,210;book:330,24;loan:636,110</pre>

<h3>2. Interactive ER editor and bidirectional SQL sync</h3>
<p>Here the tables are defined directly in the editor. Open <strong>Tables</strong> → <strong>ER diagram</strong> and try:</p>
<ul>
    <li>Click <strong>+ Table</strong> to add a new table (e.g. <code>teacher</code>) — the <code>CREATE TABLE</code> statement is inserted into SQL automatically.</li>
    <li>Click <strong>+ Relation</strong> and choose <strong>N : M</strong> between <code>student</code> and <code>course</code> — CodeLab automatically creates a junction table with a composite primary key and two foreign keys.</li>
    <li>Click <strong>Edit</strong> or <strong>Data</strong> on a table header to modify columns or sample <code>INSERT INTO</code> rows. Comments and the final <code>SELECT</code> stay untouched, and <strong>Ctrl+Z</strong> undoes diagram edits in Monaco.</li>
</ul>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erddl002">-- School database sandbox (edit in SQL or visually in the ER diagram)
CREATE TABLE student (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    class_name VARCHAR(10) NOT NULL
);

CREATE TABLE course (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(80) NOT NULL UNIQUE
);

INSERT INTO student (id, name, class_name) VALUES
    (1, 'Ana Petrovic', '3-1'),
    (2, 'Marko Ilic', '3-2');

INSERT INTO course (id, title) VALUES
    (1, 'Databases'),
    (2, 'Programming');

SELECT * FROM student;
</pre>

<h3>3. Schema Linter: automatic design warnings</h3>
<p>Open <strong>Tables</strong> → <strong>ER diagram</strong> below and click the yellow <strong>Warnings</strong> button. CodeLab flags common schema mistakes right on the diagram: a table without a <code>PRIMARY KEY</code>, a <code>VARCHAR</code> column missing its length, and a foreign key whose type does not match the referenced primary key. Now click <strong>Run</strong>: MariaDB rejects the missing <code>VARCHAR</code> length with a syntax error, the same mistake the diagram showed before running. Fix the schema (for example <code>VARCHAR(80)</code>, a primary key for <code>invoice</code> and <code>customer_id INT</code>) until the warnings disappear and the code runs.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erlnt003">CREATE TABLE customer (
    id INT PRIMARY KEY,
    name VARCHAR
);

CREATE TABLE invoice (
    customer_id VARCHAR(20),
    total DECIMAL(10, 2),
    FOREIGN KEY (customer_id) REFERENCES customer (id)
);

SELECT * FROM customer;
</pre>

<h3>4. All relationship types: 1:1, 1:N and N:M</h3>
<p>An online shop in a hidden setup. Open <strong>Tables</strong> &rarr; <strong>ER diagram</strong> and compare the line ends: <code>customer_profile</code> shares its primary key with <code>customer</code> (one to one), a customer has many <code>orders</code> (one to many), and <code>order_item</code> links orders and products many to many with a composite primary key. The query uses all five tables, so every join is highlighted.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-ershop04">SELECT c.name, p.city, COUNT(DISTINCT o.id) AS orders, SUM(oi.quantity * pr.price) AS total
FROM customer c
LEFT JOIN customer_profile p ON p.customer_id = c.id
LEFT JOIN orders o ON o.customer_id = c.id
LEFT JOIN order_item oi ON oi.order_id = o.id
LEFT JOIN product pr ON pr.id = oi.product_id
GROUP BY c.id, c.name, p.city
ORDER BY total DESC;
</pre><pre class="codelab-setup">CREATE TABLE customer (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL
);

CREATE TABLE customer_profile (
    customer_id INT PRIMARY KEY,
    phone VARCHAR(20),
    city VARCHAR(40),
    FOREIGN KEY (customer_id) REFERENCES customer (id) ON DELETE CASCADE
);

CREATE TABLE product (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    price DECIMAL(8, 2) NOT NULL
);

CREATE TABLE orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    order_date DATE NOT NULL,
    FOREIGN KEY (customer_id) REFERENCES customer (id)
);

CREATE TABLE order_item (
    order_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    PRIMARY KEY (order_id, product_id),
    FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES product (id)
);

INSERT INTO customer (id, name) VALUES (1, 'Jelena Markovic'), (2, 'Nikola Popovic'), (3, 'Ivana Djordjevic');
INSERT INTO customer_profile (customer_id, phone, city) VALUES (1, '064111222', 'Beograd'), (2, '065333444', 'Nis');
INSERT INTO product (id, name, price) VALUES (1, 'Keyboard', 2500.00), (2, 'Mouse', 1200.00), (3, 'Monitor', 18000.00);
INSERT INTO orders (id, customer_id, order_date) VALUES (1, 1, '2026-11-02'), (2, 1, '2026-11-20'), (3, 2, '2026-11-21');
INSERT INTO order_item (order_id, product_id, quantity) VALUES (1, 1, 1), (1, 2, 2), (2, 3, 1), (3, 2, 1);
</pre>

<h3>5. ALTER TABLE changes the diagram</h3>
<p>The two tables start without a relationship; the two <code>ALTER TABLE</code> statements add a column and a foreign key with <code>ON DELETE SET NULL</code>. Comment out the <code>ALTER TABLE</code> lines with <code>--</code> and watch the line between the tables disappear, then bring them back.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-eralt005">-- Step 1: two separate tables
CREATE TABLE department (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL
);

CREATE TABLE employee (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL
);

-- Step 2: ALTER TABLE adds a column and a relationship
ALTER TABLE employee ADD COLUMN department_id INT;
ALTER TABLE employee ADD CONSTRAINT fk_employee_department
    FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE SET NULL;

INSERT INTO department (id, name) VALUES (1, 'IT'), (2, 'Sales');
INSERT INTO employee (id, name, department_id) VALUES (1, 'Petar', 1), (2, 'Milica', 2), (3, 'Luka', 1);

SELECT e.name, d.name AS department
FROM employee e
JOIN department d ON d.id = e.department_id
ORDER BY d.name, e.name;
</pre>

<h3>6. A table related to itself</h3>
<p>Every employee may have a manager who is also an employee, so the foreign key <code>manager_id</code> points to its own table. The ER diagram draws the relationship as a loop. The recursive query walks the chain of command level by level.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erself06">-- Each employee may have a manager, who is also an employee
CREATE TABLE employee (
    id INT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    manager_id INT NULL,
    FOREIGN KEY (manager_id) REFERENCES employee (id)
);

INSERT INTO employee (id, name, manager_id) VALUES
    (1, 'Director Vesna', NULL),
    (2, 'Head of IT Dragan', 1),
    (3, 'Head of Sales Maja', 1),
    (4, 'Developer Stefan', 2),
    (5, 'Developer Tijana', 2),
    (6, 'Seller Ognjen', 3);

-- The chain of command, level by level
WITH RECURSIVE chain AS (
    SELECT id, name, manager_id, 0 AS level FROM employee WHERE manager_id IS NULL
    UNION ALL
    SELECT e.id, e.name, e.manager_id, c.level + 1
    FROM employee e
    JOIN chain c ON e.manager_id = c.id
)
SELECT CONCAT(REPEAT('    ', level), name) AS hierarchy
FROM chain
ORDER BY level, id;
</pre>

<h3>7. ON DELETE CASCADE and SET NULL in action</h3>
<p>Deleting the class <code>3-1</code> keeps its students but sets their <code>class_id</code> to NULL; deleting the student Vuk also deletes his grades. Run it, then change <code>SET NULL</code> to <code>CASCADE</code> (or the other way round) in the code or with <strong>Edit</strong> on the diagram and run again: the result shows the difference.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-ercas007">CREATE TABLE class_group (
    id INT PRIMARY KEY,
    name VARCHAR(10) NOT NULL
);

CREATE TABLE student (
    id INT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    class_id INT NULL,
    FOREIGN KEY (class_id) REFERENCES class_group (id) ON DELETE SET NULL
);

CREATE TABLE grade (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    mark INT NOT NULL,
    FOREIGN KEY (student_id) REFERENCES student (id) ON DELETE CASCADE
);

INSERT INTO class_group (id, name) VALUES (1, '3-1'), (2, '3-2');
INSERT INTO student (id, name, class_id) VALUES (1, 'Ana', 1), (2, 'Bojan', 1), (3, 'Vuk', 2);
INSERT INTO grade (student_id, mark) VALUES (1, 5), (1, 4), (2, 3), (3, 5);

-- Delete one class and one student, then look at what is left
DELETE FROM class_group WHERE id = 1;
DELETE FROM student WHERE id = 3;

SELECT s.name, s.class_id, COUNT(g.id) AS grades
FROM student s
LEFT JOIN grade g ON g.student_id = s.id
GROUP BY s.id, s.name, s.class_id;
SELECT COUNT(*) AS grades_left FROM grade;
</pre>

<h3>8. Task: extend a locked schema</h3>
<p>The cinema tables <code>movie</code>, <code>hall</code> and <code>screening</code> are hidden and locked. Follow the steps in the comment: add the table <code>ticket</code> with <strong>+ Table</strong>, connect it to <code>screening</code> with <strong>+ Relation</strong>, then insert tickets and count them per screening. The locked tables cannot be changed, but your new table can refer to them.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erext008">-- Task: tickets for the cinema.
-- 1. In the ER diagram click + Table and add the table ticket with the columns
--    id (INT, PK, AI), seat (INT, NOT NULL) and price (DECIMAL(6,2)).
-- 2. Click + Relation: ticket to screening, 1 : N.
-- 3. Add a few tickets with INSERT and count them per screening.
SELECT s.id, m.title, h.name AS hall, s.starts_at
FROM screening s
JOIN movie m ON m.id = s.movie_id
JOIN hall h ON h.id = s.hall_id
ORDER BY s.starts_at;
</pre><pre class="codelab-setup">CREATE TABLE movie (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(100) NOT NULL,
    minutes INT NOT NULL
);

CREATE TABLE hall (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(20) NOT NULL,
    seats INT NOT NULL
);

CREATE TABLE screening (
    id INT AUTO_INCREMENT PRIMARY KEY,
    movie_id INT NOT NULL,
    hall_id INT NOT NULL,
    starts_at DATETIME NOT NULL,
    FOREIGN KEY (movie_id) REFERENCES movie (id),
    FOREIGN KEY (hall_id) REFERENCES hall (id)
);

INSERT INTO movie (id, title, minutes) VALUES (1, 'Maratonci trce pocasni krug', 92), (2, 'Ko to tamo peva', 86);
INSERT INTO hall (id, name, seats) VALUES (1, 'Hall A', 120), (2, 'Hall B', 60);
INSERT INTO screening (id, movie_id, hall_id, starts_at) VALUES
    (1, 1, 1, '2026-12-05 18:00:00'), (2, 2, 2, '2026-12-05 20:30:00'), (3, 1, 2, '2026-12-06 19:00:00');
</pre>

<h3>How teachers use it</h3>
<p>Log in as <strong>teacher</strong> (password <code>Demo-2026</code>), edit any page and open the <strong>CodeLab</strong> TinyMCE dialog with language <strong>SQL (MySQL)</strong>. Pick one of the starter database templates (<em>SQL: School gradebook</em>, <em>SQL: Library database</em>, <em>SQL: Online shop</em>) and click <strong>ER diagram</strong> next to the hidden setup field to design tables visually. The same ER editor is available next to the hidden prefix field when creating MySQL quiz questions.</p>
HTML;
}

/**
 * Interactive SQL ER diagram demo page in Serbian.
 */
function demo_er_html_sr(): string {
    return <<<'HTML'
<p>CodeLab automatski generiše interaktivni <strong>ER dijagram</strong> na osnovu SQL tabela, podržava <strong>Crow's Foot</strong> i <strong>Chen</strong> notaciju, uživo ističe <code>JOIN</code> putanju dok pišete upit, prikazuje upozorenja za dizajn šeme (Schema Linter) i dvosmerno sinhronizuje izmene na dijagramu sa SQL kodom.</p>

<h3>1. Skrivene tabele, ER dijagram i isticanje JOIN putanje</h3>
<p>Kliknite <strong>Tabele</strong> u traci alata ispod, pa izaberite <strong>ER dijagram</strong>. Četiri tabele biblioteke nalaze se u skrivenoj postavci (označene su kao zaključane). Isprobajte preklopnik <strong>Crow's Foot / Chen</strong>, prevlačenje tabela, zumiranje i izvoz u SVG/PNG. Obratite pažnju kako se <code>JOIN</code> veze i kolone korišćene u <code>SELECT</code> upitu automatski ističu — probajte da izmenite upit!</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erlib001">SELECT b.title, a.name AS autor, m.full_name AS clan, l.loan_date
FROM loan l
JOIN book b ON b.id = l.book_id
JOIN author a ON a.id = b.author_id
JOIN member m ON m.id = l.member_id
ORDER BY l.loan_date;
</pre><pre class="codelab-setup">CREATE TABLE author (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL
);

CREATE TABLE book (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    author_id INT NOT NULL,
    year_published INT,
    FOREIGN KEY (author_id) REFERENCES author (id) ON DELETE CASCADE
);

CREATE TABLE member (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(80) NOT NULL,
    email VARCHAR(120) UNIQUE
);

CREATE TABLE loan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    book_id INT NOT NULL,
    member_id INT NOT NULL,
    loan_date DATE NOT NULL,
    FOREIGN KEY (book_id) REFERENCES book (id) ON DELETE CASCADE,
    FOREIGN KEY (member_id) REFERENCES member (id) ON DELETE CASCADE
);

INSERT INTO author (id, name) VALUES
    (1, 'Ivo Andric'),
    (2, 'Mesa Selimovic');

INSERT INTO book (id, title, author_id, year_published) VALUES
    (1, 'Na Drini cuprija', 1, 1945),
    (2, 'Prokleta avlija', 1, 1954),
    (3, 'Dervis i smrt', 2, 1966);

INSERT INTO member (id, full_name, email) VALUES
    (1, 'Milan Jovanovic', 'milan@example.com'),
    (2, 'Sara Nikolic', 'sara@example.com');

INSERT INTO loan (id, book_id, member_id, loan_date) VALUES
    (1, 1, 1, '2026-10-01'),
    (2, 3, 2, '2026-10-05');
</pre><pre class="codelab-erlayout">author:24,24;member:24,210;book:330,24;loan:636,110</pre>

<h3>2. Interaktivno uređivanje ER dijagrama i dvosmerna sinhronizacija</h3>
<p>Ovde su tabele definisane direktno u editoru. Otvorite <strong>Tabele</strong> → <strong>ER dijagram</strong> i isprobajte:</p>
<ul>
    <li>Kliknite <strong>+ Tabela</strong> da dodate novu tabelu (npr. <code>nastavnik</code>) — naredba <code>CREATE TABLE</code> se automatski ubacuje u SQL kod.</li>
    <li>Kliknite <strong>+ Veza</strong> i izaberite <strong>N : M</strong> između tabela <code>student</code> i <code>course</code> — CodeLab automatski kreira veznu tabelu sa složenim primarnim ključem i dva strana ključa.</li>
    <li>Kliknite <strong>Edit</strong> ili <strong>Data</strong> u zaglavlju tabele da promenite kolone ili probne <code>INSERT INTO</code> redove. Komentari i završni <code>SELECT</code> ostaju netaknuti, a <strong>Ctrl+Z</strong> poništava izmene sa dijagrama.</li>
</ul>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erddl002">-- Školska baza (menjajte u SQL editoru ili vizuelno na ER dijagramu)
CREATE TABLE student (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    class_name VARCHAR(10) NOT NULL
);

CREATE TABLE course (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(80) NOT NULL UNIQUE
);

INSERT INTO student (id, name, class_name) VALUES
    (1, 'Ana Petrovic', '3-1'),
    (2, 'Marko Ilic', '3-2');

INSERT INTO course (id, title) VALUES
    (1, 'Baze podataka'),
    (2, 'Programiranje');

SELECT * FROM student;
</pre>

<h3>3. Schema Linter: automatska upozorenja dizajna baze</h3>
<p>Otvorite <strong>Tabele</strong> → <strong>ER dijagram</strong> ispod i kliknite žuto dugme <strong>Upozorenja</strong>. CodeLab na samom dijagramu ukazuje na česte greške: tabela bez <code>PRIMARY KEY</code>, kolona tipa <code>VARCHAR</code> bez zadate dužine i strani ključ čiji tip ne odgovara referenciranom primarnom ključu. Zatim kliknite <strong>Pokreni</strong>: MariaDB odbija <code>VARCHAR</code> bez dužine kao sintaksnu grešku, istu grešku koju je dijagram pokazao pre pokretanja. Popravite šemu (na primer <code>VARCHAR(80)</code>, primarni ključ za <code>racun</code> i <code>kupac_id INT</code>) dok upozorenja ne nestanu i kod ne proradi.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erlnt003">CREATE TABLE kupac (
    id INT PRIMARY KEY,
    ime VARCHAR
);

CREATE TABLE racun (
    kupac_id VARCHAR(20),
    iznos DECIMAL(10, 2),
    FOREIGN KEY (kupac_id) REFERENCES kupac (id)
);

SELECT * FROM kupac;
</pre>

<h3>4. Sve vrste veza: 1:1, 1:N i N:M</h3>
<p>Internet prodavnica u skrivenoj postavci. Otvorite <strong>Tabele</strong> &rarr; <strong>ER dijagram</strong> i uporedite krajeve linija: <code>customer_profile</code> deli primarni ključ sa tabelom <code>customer</code> (jedan prema jedan), kupac ima više porudžbina <code>orders</code> (jedan prema više), a <code>order_item</code> povezuje porudžbine i proizvode više prema više, sa složenim primarnim ključem. Upit koristi svih pet tabela, pa je istaknuto svako spajanje.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-ershop04">SELECT c.name, p.city, COUNT(DISTINCT o.id) AS orders, SUM(oi.quantity * pr.price) AS total
FROM customer c
LEFT JOIN customer_profile p ON p.customer_id = c.id
LEFT JOIN orders o ON o.customer_id = c.id
LEFT JOIN order_item oi ON oi.order_id = o.id
LEFT JOIN product pr ON pr.id = oi.product_id
GROUP BY c.id, c.name, p.city
ORDER BY total DESC;
</pre><pre class="codelab-setup">CREATE TABLE customer (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL
);

CREATE TABLE customer_profile (
    customer_id INT PRIMARY KEY,
    phone VARCHAR(20),
    city VARCHAR(40),
    FOREIGN KEY (customer_id) REFERENCES customer (id) ON DELETE CASCADE
);

CREATE TABLE product (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    price DECIMAL(8, 2) NOT NULL
);

CREATE TABLE orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    order_date DATE NOT NULL,
    FOREIGN KEY (customer_id) REFERENCES customer (id)
);

CREATE TABLE order_item (
    order_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    PRIMARY KEY (order_id, product_id),
    FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES product (id)
);

INSERT INTO customer (id, name) VALUES (1, 'Jelena Markovic'), (2, 'Nikola Popovic'), (3, 'Ivana Djordjevic');
INSERT INTO customer_profile (customer_id, phone, city) VALUES (1, '064111222', 'Beograd'), (2, '065333444', 'Nis');
INSERT INTO product (id, name, price) VALUES (1, 'Keyboard', 2500.00), (2, 'Mouse', 1200.00), (3, 'Monitor', 18000.00);
INSERT INTO orders (id, customer_id, order_date) VALUES (1, 1, '2026-11-02'), (2, 1, '2026-11-20'), (3, 2, '2026-11-21');
INSERT INTO order_item (order_id, product_id, quantity) VALUES (1, 1, 1), (1, 2, 2), (2, 3, 1), (3, 2, 1);
</pre>

<h3>5. ALTER TABLE menja dijagram</h3>
<p>Dve tabele na početku nisu povezane; dve naredbe <code>ALTER TABLE</code> dodaju kolonu i strani ključ sa <code>ON DELETE SET NULL</code>. Pretvorite redove sa <code>ALTER TABLE</code> u komentar pomoću <code>--</code> i gledajte kako linija između tabela nestaje, pa ih vratite.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-eralt005">-- Korak 1: dve odvojene tabele
CREATE TABLE department (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL
);

CREATE TABLE employee (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL
);

-- Korak 2: ALTER TABLE dodaje kolonu i vezu
ALTER TABLE employee ADD COLUMN department_id INT;
ALTER TABLE employee ADD CONSTRAINT fk_employee_department
    FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE SET NULL;

INSERT INTO department (id, name) VALUES (1, 'IT'), (2, 'Sales');
INSERT INTO employee (id, name, department_id) VALUES (1, 'Petar', 1), (2, 'Milica', 2), (3, 'Luka', 1);

SELECT e.name, d.name AS department
FROM employee e
JOIN department d ON d.id = e.department_id
ORDER BY d.name, e.name;
</pre>

<h3>6. Tabela povezana sama sa sobom</h3>
<p>Svaki zaposleni može imati šefa koji je takođe zaposleni, pa strani ključ <code>manager_id</code> pokazuje na sopstvenu tabelu. ER dijagram crta tu vezu kao petlju. Rekurzivni upit prolazi kroz lanac rukovođenja nivo po nivo.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erself06">-- Svaki zaposleni može imati šefa, koji je takođe zaposleni
CREATE TABLE employee (
    id INT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    manager_id INT NULL,
    FOREIGN KEY (manager_id) REFERENCES employee (id)
);

INSERT INTO employee (id, name, manager_id) VALUES
    (1, 'Director Vesna', NULL),
    (2, 'Head of IT Dragan', 1),
    (3, 'Head of Sales Maja', 1),
    (4, 'Developer Stefan', 2),
    (5, 'Developer Tijana', 2),
    (6, 'Seller Ognjen', 3);

-- Lanac rukovođenja, nivo po nivo
WITH RECURSIVE chain AS (
    SELECT id, name, manager_id, 0 AS level FROM employee WHERE manager_id IS NULL
    UNION ALL
    SELECT e.id, e.name, e.manager_id, c.level + 1
    FROM employee e
    JOIN chain c ON e.manager_id = c.id
)
SELECT CONCAT(REPEAT('    ', level), name) AS hierarchy
FROM chain
ORDER BY level, id;
</pre>

<h3>7. ON DELETE CASCADE i SET NULL na delu</h3>
<p>Brisanje odeljenja <code>3-1</code> zadržava njegove učenike, ali im postavlja <code>class_id</code> na NULL; brisanje učenika Vuka briše i njegove ocene. Pokrenite primer, zatim promenite <code>SET NULL</code> u <code>CASCADE</code> (ili obrnuto) u kodu ili preko <strong>Edit</strong> na dijagramu i pokrenite ponovo: rezultat pokazuje razliku.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-ercas007">CREATE TABLE class_group (
    id INT PRIMARY KEY,
    name VARCHAR(10) NOT NULL
);

CREATE TABLE student (
    id INT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    class_id INT NULL,
    FOREIGN KEY (class_id) REFERENCES class_group (id) ON DELETE SET NULL
);

CREATE TABLE grade (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    mark INT NOT NULL,
    FOREIGN KEY (student_id) REFERENCES student (id) ON DELETE CASCADE
);

INSERT INTO class_group (id, name) VALUES (1, '3-1'), (2, '3-2');
INSERT INTO student (id, name, class_id) VALUES (1, 'Ana', 1), (2, 'Bojan', 1), (3, 'Vuk', 2);
INSERT INTO grade (student_id, mark) VALUES (1, 5), (1, 4), (2, 3), (3, 5);

-- Obrišite jedno odeljenje i jednog učenika, pa pogledajte šta je ostalo
DELETE FROM class_group WHERE id = 1;
DELETE FROM student WHERE id = 3;

SELECT s.name, s.class_id, COUNT(g.id) AS grades
FROM student s
LEFT JOIN grade g ON g.student_id = s.id
GROUP BY s.id, s.name, s.class_id;
SELECT COUNT(*) AS grades_left FROM grade;
</pre>

<h3>8. Zadatak: proširite zaključanu šemu</h3>
<p>Tabele bioskopa <code>movie</code>, <code>hall</code> i <code>screening</code> su skrivene i zaključane. Pratite korake iz komentara: dodajte tabelu <code>ticket</code> pomoću <strong>+ Tabela</strong>, povežite je sa tabelom <code>screening</code> pomoću <strong>+ Veza</strong>, pa unesite karte i prebrojte ih po projekciji. Zaključane tabele ne mogu da se menjaju, ali nova tabela može da se poziva na njih.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erext008">-- Zadatak: karte za bioskop.
-- 1. Na ER dijagramu kliknite + Tabela i dodajte tabelu ticket sa kolonama
--    id (INT, PK, AI), seat (INT, NOT NULL) i price (DECIMAL(6,2)).
-- 2. Kliknite + Veza: ticket prema screening, 1 : N.
-- 3. Dodajte nekoliko karata naredbom INSERT i prebrojte ih po projekciji.
SELECT s.id, m.title, h.name AS hall, s.starts_at
FROM screening s
JOIN movie m ON m.id = s.movie_id
JOIN hall h ON h.id = s.hall_id
ORDER BY s.starts_at;
</pre><pre class="codelab-setup">CREATE TABLE movie (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(100) NOT NULL,
    minutes INT NOT NULL
);

CREATE TABLE hall (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(20) NOT NULL,
    seats INT NOT NULL
);

CREATE TABLE screening (
    id INT AUTO_INCREMENT PRIMARY KEY,
    movie_id INT NOT NULL,
    hall_id INT NOT NULL,
    starts_at DATETIME NOT NULL,
    FOREIGN KEY (movie_id) REFERENCES movie (id),
    FOREIGN KEY (hall_id) REFERENCES hall (id)
);

INSERT INTO movie (id, title, minutes) VALUES (1, 'Maratonci trce pocasni krug', 92), (2, 'Ko to tamo peva', 86);
INSERT INTO hall (id, name, seats) VALUES (1, 'Hall A', 120), (2, 'Hall B', 60);
INSERT INTO screening (id, movie_id, hall_id, starts_at) VALUES
    (1, 1, 1, '2026-12-05 18:00:00'), (2, 2, 2, '2026-12-05 20:30:00'), (3, 1, 2, '2026-12-06 19:00:00');
</pre>

<h3>Kako ga koristi nastavnik</h3>
<p>Prijavite se kao <strong>teacher</strong> (lozinka <code>Demo-2026</code>), uredite bilo koju stranicu i otvorite <strong>CodeLab</strong> dijalog u TinyMCE editoru sa jezikom <strong>SQL (MySQL)</strong>. Izaberite jedan od gotovih šablona baza (<em>SQL: Školski dnevnik</em>, <em>SQL: Biblioteka</em>, <em>SQL: Prodavnica</em>) i kliknite <strong>ER dijagram</strong> pored polja za skrivenu postavku da vizuelno uredite šemu. Isti ER editor dostupan je i pored polja za prefiks pri pravljenju MySQL pitanja u kvizu.</p>
HTML;
}

/**
 * Detailed HTML guide for CodeLab Runner in English.
 */
function demo_guide_html_en(): string {
    return <<<'HTML'
<div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
    <div class="mb-3">
        <h3 class="fw-bold mb-0 text-primary">CodeLab Runner &amp; Admin Guide</h3>
        <p class="text-muted mb-0">Where programs run, how they are isolated, and how to set up the servers and Moodle</p>
    </div>
    <hr>

    <h4 class="fw-bold mt-3 mb-2">1. Where programs run</h4>
    <p>CodeLab examples and questions support <strong>27 languages</strong>. Each one runs in one of three places:</p>
    <ul>
        <li><strong>In the browser:</strong> Python (Pyodide, with <code>input()</code>, Step and turtle graphics) and HTML / CSS / JS (a sandboxed preview frame with a console). No server load; this also works for guests.</li>
        <li><strong>On the CodeLab runner:</strong> C, C++, Java, C#, Python, JavaScript, TypeScript, Pascal, PHP, Bash, Go, Rust, R, Ruby, Lua, Kotlin, Perl, Octave, Julia, Scheme, Dart, Scala, Elixir, Swift, Haskell and SQL (MariaDB). Runs are interactive: the program asks for input while it runs, as in a terminal. C and C++ also have Step (the GDB debugger, Memory view) and Safe mode (AddressSanitizer and UndefinedBehaviorSanitizer).</li>
        <li><strong>On Jobe:</strong> C, C++, Java, C#, Python, JavaScript, Pascal and PHP, with the whole input given before the run.</li>
    </ul>
    <p><strong>Grading</strong> of quiz questions is always done on a server, never in the browser: on Jobe, or on the runner through its signed <code>POST /run</code> API. The runner grades like Jobe (the same statuses for compile errors, runtime errors and time limits), so a question gives the same grade on both.</p>

    <h4 class="fw-bold mt-4 mb-2">2. How a run is protected</h4>
    <div class="p-3 bg-light rounded-3 mb-3 border">
        <ol class="mb-0">
            <li><strong>Signed token:</strong> when a reader clicks <em>Run</em>, Moodle signs a short-lived token with the shared secret (<code>CODELAB_SECRET</code>). It carries only the numeric user id.</li>
            <li><strong>WebSocket session:</strong> the browser opens <code>wss://&lt;runner&gt;/session</code> with the token and streams the code, the input and the output.</li>
            <li><strong>Bubblewrap sandbox (<code>bwrap</code>):</strong> every compilation and run is in its own Linux namespace:
                <ul>
                    <li>no network;</li>
                    <li>only <code>/usr</code> and <code>/etc</code> of the server, read-only, so compilers must be installed under <code>/usr</code>;</li>
                    <li>a private working folder and a small temporary folder;</li>
                    <li>limits with <code>prlimit</code>: CPU time, memory (the JVM, Mono and Node.js get a heap limit instead), file size and output size.</li>
                </ul>
            </li>
            <li><strong>SQL:</strong> each run gets its own temporary MariaDB database and user (<code>cl_...</code>), with a 5 second limit per statement; both are dropped at the end.</li>
            <li><strong>Moodle side:</strong> a rate limit per user and a size limit for code and input protect the servers.</li>
        </ol>
    </div>

    <h4 class="fw-bold mt-4 mb-2">3. Setting up your own runner</h4>
    <p>The runner (open source, <a href="https://github.com/blagojevicboban/codelab-runner">github.com/blagojevicboban/codelab-runner</a>) is a small Node.js service for Ubuntu 24.04:</p>
    <pre class="bg-dark text-light p-3 rounded-3" style="font-size: 13px;"><code># 1. The base: sandbox, C/C++, Java, C#, debugger, SQL, Python, Node.js, Pascal, PHP
sudo apt-get install bubblewrap build-essential gdb openjdk-21-jdk-headless mono-mcs mariadb-server \
    python3 nodejs fp-compiler php-cli

# 2. Optional languages from Ubuntu (each is offered only when installed)
sudo apt-get install golang-go rustc r-base-core ruby lua5.4 perl octave guile-3.0 elixir ghc kotlin scala
# Julia, Dart and Swift come from their own downloads, installed under /usr

# 3. Service and settings
sudo cp deploy/codelab-runner.service /etc/systemd/system/
sudo cp deploy/codelab-runner.env.example /etc/codelab-runner.env
# Edit /etc/codelab-runner.env: CODELAB_SECRET, CODELAB_ORIGINS, MariaDB password
sudo systemctl daemon-reload &amp;&amp; sudo systemctl enable --now codelab-runner

# 4. Check: the languages the server offers
curl -s http://127.0.0.1:8090/health</code></pre>

    <h4 class="fw-bold mt-4 mb-2">4. Moodle settings</h4>
    <p><em>Site administration &gt; Plugins &gt; Text editors &gt; TinyMCE editor &gt; CodeLab</em>:</p>
    <ul>
        <li><strong>Server for running and grading:</strong> Automatic (Jobe when it is set, otherwise the runner), Jobe, or CodeLab runner (no Jobe needed). Interactive runs, Step and SQL always use the runner.</li>
        <li><strong>Address of the interactive server</strong> (<code>wss://runner.example.org</code>) and <strong>Secret of the interactive server</strong> (the same as <code>CODELAB_SECRET</code>).</li>
        <li><strong>Jobe server:</strong> for example <code>https://jobe.example.org</code>, or empty to use only the runner.</li>
        <li><strong>Connection key</strong> (optional): instead of your own servers, a hosted CodeLab runner with all languages. It is a paid plan with a monthly quota of runs, provided by the author of CodeLab (ask at boban.blagojevic@tsp.edu.rs).</li>
        <li><strong>Python in the browser:</strong> on (Chrome or Edge 137+; other browsers run Python on the server).</li>
        <li><strong>Languages:</strong> the languages teachers can choose; only those installed on the server run there.</li>
    </ul>
    <p>The settings page tests Jobe and the runner, shows their versions and measures their speed.</p>

    <h4 class="fw-bold mt-4 mb-2">5. The editor for readers</h4>
    <ul>
        <li><strong>Themes:</strong> Visual Studio Light, Visual Studio Dark, High Contrast Dark, or Automatic (follows the site and the system). The administrator sets the default, the teacher can choose one per example, and readers switch with the theme button.</li>
        <li><strong>Interface in 29 languages</strong>, screen reader and keyboard friendly console, zoom with Ctrl and the mouse wheel, full screen, and input from a phone keyboard.</li>
        <li><strong>Help:</strong> typing help and program templates for every language, tooltips for beginners, explanations of 40 common compiler errors, and optional AI explanations through Moodle's AI subsystem.</li>
    </ul>
</div>
HTML;
}

/**
 * Detailed HTML guide for CodeLab Runner in Serbian.
 */
function demo_guide_html_sr(): string {
    return <<<'HTML'
<div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
    <div class="mb-3">
        <h3 class="fw-bold mb-0 text-success">Vodič za admine i nastavnike: CodeLab Runner</h3>
        <p class="text-muted mb-0">Gde se programi izvršavaju, kako su izolovani i kako se podešavaju serveri i Moodle</p>
    </div>
    <hr>

    <h4 class="fw-bold mt-3 mb-2">1. Gde se programi izvršavaju</h4>
    <p>CodeLab primeri i pitanja podržavaju <strong>27 jezika</strong>. Svaki se izvršava na jednom od tri mesta:</p>
    <ul>
        <li><strong>U pregledaču:</strong> Python (Pyodide, sa <code>input()</code>, korak po korak i kornjača grafikom) i HTML / CSS / JS (izolovan prikaz stranice sa konzolom). Server nije opterećen, a radi i za goste.</li>
        <li><strong>Na CodeLab runneru:</strong> C, C++, Java, C#, Python, JavaScript, TypeScript, Pascal, PHP, Bash, Go, Rust, R, Ruby, Lua, Kotlin, Perl, Octave, Julia, Scheme, Dart, Scala, Elixir, Swift, Haskell i SQL (MariaDB). Pokretanje je interaktivno: program traži ulaz dok radi, kao u terminalu. C i C++ imaju i izvršavanje korak po korak (GDB debager, prikaz memorije) i Bezbedan režim (AddressSanitizer i UndefinedBehaviorSanitizer).</li>
        <li><strong>Na Jobe-u:</strong> C, C++, Java, C#, Python, JavaScript, Pascal i PHP, sa celim ulazom zadatim pre pokretanja.</li>
    </ul>
    <p><strong>Ocenjivanje</strong> pitanja u kvizu je uvek na serveru, nikad u pregledaču: na Jobe-u ili na runneru preko potpisanog <code>POST /run</code> API-ja. Runner ocenjuje kao Jobe (isti statusi za greške kompajliranja, greške izvršavanja i prekoračeno vreme), pa pitanje dobija istu ocenu na oba.</p>

    <h4 class="fw-bold mt-4 mb-2">2. Kako je pokretanje zaštićeno</h4>
    <div class="p-3 bg-light rounded-3 mb-3 border">
        <ol class="mb-0">
            <li><strong>Potpisan token:</strong> kad čitalac klikne <em>Pokreni</em>, Moodle zajedničkom tajnom (<code>CODELAB_SECRET</code>) potpiše kratkotrajni token. On nosi samo brojčani ID korisnika.</li>
            <li><strong>WebSocket sesija:</strong> pregledač sa tokenom otvara <code>wss://&lt;runner&gt;/session</code> i kroz nju šalje kod i ulaz, a prima izlaz.</li>
            <li><strong>Bubblewrap sandbox (<code>bwrap</code>):</strong> svako kompajliranje i pokretanje je u svom Linux namespace-u:
                <ul>
                    <li>bez mreže;</li>
                    <li>samo <code>/usr</code> i <code>/etc</code> servera, samo za čitanje, pa kompajleri moraju biti instalirani u <code>/usr</code>;</li>
                    <li>privatni radni folder i mali privremeni folder;</li>
                    <li>ograničenja preko <code>prlimit</code>: procesorsko vreme, memorija (JVM, Mono i Node.js umesto toga dobijaju ograničen heap), veličina fajlova i izlaza.</li>
                </ul>
            </li>
            <li><strong>SQL:</strong> svako pokretanje dobija svoju privremenu MariaDB bazu i korisnika (<code>cl_...</code>), sa ograničenjem od 5 sekundi po naredbi; oboje se brišu na kraju.</li>
            <li><strong>Na strani Moodle-a:</strong> ograničenje broja pokretanja po korisniku i veličine koda i ulaza štiti servere.</li>
        </ol>
    </div>

    <h4 class="fw-bold mt-4 mb-2">3. Sopstveni runner</h4>
    <p>Runner (otvoren kod, <a href="https://github.com/blagojevicboban/codelab-runner">github.com/blagojevicboban/codelab-runner</a>) je mali Node.js servis za Ubuntu 24.04:</p>
    <pre class="bg-dark text-light p-3 rounded-3" style="font-size: 13px;"><code># 1. Osnova: sandbox, C/C++, Java, C#, debager, SQL, Python, Node.js, Pascal, PHP
sudo apt-get install bubblewrap build-essential gdb openjdk-21-jdk-headless mono-mcs mariadb-server \
    python3 nodejs fp-compiler php-cli

# 2. Dodatni jezici iz Ubuntu-a (svaki se nudi samo kad je instaliran)
sudo apt-get install golang-go rustc r-base-core ruby lua5.4 perl octave guile-3.0 elixir ghc kotlin scala
# Julia, Dart i Swift se preuzimaju sa svojih sajtova i instaliraju u /usr

# 3. Servis i podešavanja
sudo cp deploy/codelab-runner.service /etc/systemd/system/
sudo cp deploy/codelab-runner.env.example /etc/codelab-runner.env
# Uredite /etc/codelab-runner.env: CODELAB_SECRET, CODELAB_ORIGINS, lozinka za MariaDB
sudo systemctl daemon-reload &amp;&amp; sudo systemctl enable --now codelab-runner

# 4. Provera: jezici koje server nudi
curl -s http://127.0.0.1:8090/health</code></pre>

    <h4 class="fw-bold mt-4 mb-2">4. Podešavanja u Moodle-u</h4>
    <p><em>Administracija sajta &gt; Dodaci &gt; Editori teksta &gt; TinyMCE editor &gt; CodeLab</em>:</p>
    <ul>
        <li><strong>Server za izvršavanje i ocenjivanje:</strong> Automatski (Jobe kad je podešen, inače runner), Jobe ili CodeLab runner (bez Jobe-a). Interaktivno pokretanje, korak po korak i SQL uvek koriste runner.</li>
        <li><strong>Adresa interaktivnog servera</strong> (<code>wss://runner.example.org</code>) i <strong>Tajna interaktivnog servera</strong> (ista kao <code>CODELAB_SECRET</code>).</li>
        <li><strong>Jobe server:</strong> na primer <code>https://jobe.example.org</code>, ili prazno ako se koristi samo runner.</li>
        <li><strong>Ključ za povezivanje</strong> (nije obavezan): umesto sopstvenih servera, hostovani CodeLab runner sa svim jezicima. To je plaćeni plan sa mesečnom kvotom pokretanja, koji daje autor CodeLab-a (ključ se traži na boban.blagojevic@tsp.edu.rs).</li>
        <li><strong>Python u pregledaču:</strong> uključeno (Chrome ili Edge 137+; drugi pregledači izvršavaju Python na serveru).</li>
        <li><strong>Jezici:</strong> jezici koje nastavnici mogu da izaberu; na serveru rade samo oni koji su na njemu instalirani.</li>
    </ul>
    <p>Stranica podešavanja testira Jobe i runner, prikazuje njihove verzije i meri im brzinu.</p>

    <h4 class="fw-bold mt-4 mb-2">5. Editor za čitaoce</h4>
    <ul>
        <li><strong>Teme:</strong> Visual Studio svetla, Visual Studio tamna, tamna visokog kontrasta ili Automatski (prati sajt i sistem). Administrator bira podrazumevanu, nastavnik može da izabere temu za svaki primer, a čitaoci je menjaju dugmetom za temu.</li>
        <li><strong>Interfejs na 29 jezika</strong>, konzola prilagođena čitačima ekrana i tastaturi, uvećanje sa Ctrl i točkićem miša, ceo ekran i unos sa tastature telefona.</li>
        <li><strong>Pomoć:</strong> pomoć pri kucanju i šabloni programa za svaki jezik, objašnjenja za početnike uz miša, objašnjenja 40 čestih grešaka kompajlera i opciona AI objašnjenja preko Moodle AI podsistema.</li>
    </ul>
</div>
HTML;
}

/**
 * Serbian language packs (Latin and Cyrillic), when the server can download them.
 */
function demo_languages(): void {
    try {
        $controller = new \tool_langimport\controller();
        $controller->install_languagepacks(['sr_lt', 'sr_cr']);
        echo "language packs: " . implode(' ', $controller->info) . "\n";
    } catch (\Throwable $e) {
        echo "language packs not installed: " . $e->getMessage() . "\n";
    }
}

/**
 * Sets the course summary and attaches the custom card cover image to overviewfiles.
 */
function demo_set_course_overview(int $courseid, string $summary, string $cardfile): void {
    global $DB;

    // 1. Set summary
    if ($summary !== '') {
        $DB->set_field('course', 'summary', $summary, ['id' => $courseid]);
        $DB->set_field('course', 'summaryformat', FORMAT_HTML, ['id' => $courseid]);
    }

    // 2. Attach overview card image
    $candidates = [
        __DIR__ . '/' . $cardfile,
        __DIR__ . '/' . basename($cardfile),
    ];
    $found = null;
    foreach ($candidates as $cand) {
        if (file_exists($cand)) {
            $found = $cand;
            break;
        }
    }

    if ($found) {
        try {
            $context = \context_course::instance($courseid);
            $fs = get_file_storage();
            $fs->delete_area_files($context->id, 'course', 'overviewfiles');
            $filerecord = [
                'contextid' => $context->id,
                'component' => 'course',
                'filearea' => 'overviewfiles',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => basename($found),
            ];
            $fs->create_file_from_pathname($filerecord, $found);
            echo "course {$courseid} overview image set: " . basename($found) . "\n";
        } catch (\Throwable $e) {
            echo "course {$courseid} overview image warning: " . $e->getMessage() . "\n";
        }
    }
}

/**
 * Restore a course from an MBZ archive.
 */
function demo_restore_course(string $shortname, string $fullname, string $mbz): int {
    global $DB;
    $folder = 'codelabdemo' . preg_replace('/[^a-zA-Z0-9]/', '', $shortname) . time();
    $path = make_backup_temp_directory($folder);
    get_file_packer('application/vnd.moodle.backup')->extract_to_pathname($mbz, $path);
    $admin = get_admin();
    $course = $DB->get_record('course', ['shortname' => $shortname]);
    if ($course) {
        $rc = new restore_controller(
            $folder,
            $course->id,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $admin->id,
            backup::TARGET_EXISTING_DELETING
        );
        $rc->execute_precheck();
        restore_dbops::delete_course_content($course->id, ['keep_roles_and_enrolments' => 1, 'keep_groups_and_groupings' => 1]);
    } else {
        $category = $DB->get_field('course_categories', 'id', [], IGNORE_MULTIPLE);
        $courseid = restore_dbops::create_new_course($fullname, $shortname, $category);
        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
        $rc = new restore_controller(
            $folder,
            $course->id,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $admin->id,
            backup::TARGET_NEW_COURSE
        );
        $rc->execute_precheck();
    }
    $rc->execute_plan();
    $rc->destroy();
    $DB->set_field('course', 'shortname', $shortname, ['id' => $course->id]);
    $DB->set_field('course', 'fullname', $fullname, ['id' => $course->id]);
    $DB->set_field('course', 'visible', 1, ['id' => $course->id]);
    demo_guest_access($course->id);
    demo_teacher_limits($course->id);
    rebuild_course_cache($course->id, true);
    echo "course {$shortname} (id {$course->id}) restored\n";
    return (int) $course->id;
}

/**
 * Guests may look at the course and run Python in their browser without an account.
 */
function demo_guest_access(int $courseid): void {
    global $DB;
    $guest = enrol_get_plugin('guest');
    $course = get_course($courseid);
    $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'guest']);
    if (!$instance) {
        $guest->add_instance($course, ['status' => ENROL_INSTANCE_ENABLED]);
    } else if ($instance->status != ENROL_INSTANCE_ENABLED) {
        $guest->update_status($instance, ENROL_INSTANCE_ENABLED);
    }

    // Allow guests on the demo course to run programs (C, C++, Java, Python...)
    $guestroles = get_archetype_roles('guest');
    if (!empty($guestroles)) {
        $guestrole = reset($guestroles);
        $context = context_course::instance($courseid);
        assign_capability('tiny/codelab:run', CAP_ALLOW, $guestrole->id, $context->id, true);
        $context->mark_dirty();
    }
}

/**
 * The demo teacher edits activities and questions, but not the course itself, its participants or its backups.
 */
function demo_teacher_limits(int $courseid): void {
    global $DB;
    $role = $DB->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);
    $context = context_course::instance($courseid);
    foreach (['moodle/course:update', 'moodle/course:enrolconfig', 'moodle/course:enrolreview', 'moodle/role:assign',
            'enrol/manual:enrol', 'enrol/manual:manage', 'enrol/guest:config', 'moodle/backup:backupcourse',
            'moodle/restore:restorecourse', 'moodle/course:reset', 'moodle/course:delete'] as $cap) {
        if (get_capability_info($cap)) {
            assign_capability($cap, CAP_PROHIBIT, $role->id, $context->id, true);
        }
    }
    $context->mark_dirty();
}

/**
 * Ensures page 22 (SQL tools) exists in section 1.
 */
function demo_ensure_sqltools(int $courseid, string $lang): void {
    global $DB, $CFG;
    require_once($CFG->dirroot . '/course/modlib.php');

    $title = ($lang === 'en')
        ? '22. SQL tools: typing help, error explanations, step by step, plans, transactions and relational algebra'
        : '22. SQL alati: pomoć pri kucanju, objašnjenja grešaka, korak po korak, planovi, transakcije i relaciona algebra';
    $content = ($lang === 'en') ? demo_sqltools_html_en() : demo_sqltools_html_sr();

    $page = $DB->get_record_select('page', "course = ? AND name LIKE ?", [$courseid, '22. SQL%']);
    if ($page) {
        $page->name = $title;
        $page->content = $content;
        $page->timemodified = time();
        $DB->update_record('page', $page);
        echo "Updated SQL tools page in course {$courseid} ({$lang})\n";
        return;
    }
    $moduleinfo = (object) [
        'modulename' => 'page',
        'module' => $DB->get_field('modules', 'id', ['name' => 'page'], MUST_EXIST),
        'course' => $courseid,
        'section' => 1,
        'visible' => 1,
        'visibleoncoursepage' => 1,
        'name' => $title,
        'intro' => '',
        'introformat' => FORMAT_HTML,
        'content' => $content,
        'contentformat' => FORMAT_HTML,
        'display' => 5,
        'printintro' => 0,
        'printlastmodified' => 0,
    ];
    add_moduleinfo($moduleinfo, get_course($courseid));
    echo "Added SQL tools page in course {$courseid} ({$lang})\n";
}

/**
 * SQL tools demo page in English.
 */
function demo_sqltools_html_en(): string {
    return <<<'HTML'
<p>Every MySQL example that runs has these tools: typing help that knows the tables, explanations of MariaDB errors, <strong>Step by step</strong>, <strong>Plan</strong>, <strong>Transactions</strong> and <strong>Relational algebra</strong> in the toolbar, and sample data in the ER diagram.</p>

<h3>1. Typing help and error explanations</h3>
<p>Type <code>b.</code> or <code>a.</code> in the editor: only the columns of that table are offered, also for the hidden tables. Then click <strong>Run</strong>: the column <code>yeer</code> does not exist, and the explanation under the console says so, with a link to the line.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erhelp01">SELECT b.title, a.name
FROM book b
JOIN author a ON a.id = b.author_id
WHERE b.yeer &gt; 1950;
</pre><pre class="codelab-setup">CREATE TABLE author (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL
);

CREATE TABLE book (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    author_id INT NOT NULL,
    year INT,
    FOREIGN KEY (author_id) REFERENCES author (id)
);

INSERT INTO author (id, name) VALUES (1, 'Ivo Andric'), (2, 'Mesa Selimovic'), (3, 'Milos Crnjanski');
INSERT INTO book (id, title, author_id, year) VALUES
    (1, 'Na Drini cuprija', 1, 1945),
    (2, 'Prokleta avlija', 1, 1954),
    (3, 'Dervis i smrt', 2, 1966),
    (4, 'Seobe', 3, 1929),
    (5, 'Tvrdjava', 2, 1970);
</pre>

<h3>2. A query step by step</h3>
<p>Click <strong>Step by step</strong>: the query is shown in the order the database works it out (FROM and JOIN, WHERE, GROUP BY with the size of each group, HAVING and SELECT, ORDER BY, LIMIT), with the table after each step.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-ersteps02">SELECT a.name, COUNT(*) AS books, MIN(b.year) AS first
FROM book b
JOIN author a ON a.id = b.author_id
WHERE b.year &gt; 1930
GROUP BY a.name
HAVING books &gt;= 1
ORDER BY books DESC
LIMIT 2;
</pre><pre class="codelab-setup">CREATE TABLE author (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL
);

CREATE TABLE book (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    author_id INT NOT NULL,
    year INT,
    FOREIGN KEY (author_id) REFERENCES author (id)
);

INSERT INTO author (id, name) VALUES (1, 'Ivo Andric'), (2, 'Mesa Selimovic'), (3, 'Milos Crnjanski');
INSERT INTO book (id, title, author_id, year) VALUES
    (1, 'Na Drini cuprija', 1, 1945),
    (2, 'Prokleta avlija', 1, 1954),
    (3, 'Dervis i smrt', 2, 1966),
    (4, 'Seobe', 3, 1929),
    (5, 'Tvrdjava', 2, 1970);
</pre>

<h3>3. Plan and indexes on a large table</h3>
<p>The code makes a table of 100000 rows. Click <strong>Plan</strong>: MariaDB reads every row to find city 7. Remove <code>--</code> before <code>CREATE INDEX</code> and click <strong>Plan</strong> again: now the rows are found through the index.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erplan03">CREATE TABLE measurement AS
SELECT seq AS id, seq % 100 AS city_id, ROUND(RAND(seq) * 1000) AS value
FROM seq_1_to_100000;
-- Plan reads every row. Remove -- from the next line and press Plan again.
-- CREATE INDEX ix_city ON measurement (city_id);
SELECT COUNT(*) AS readings, AVG(value) AS average
FROM measurement
WHERE city_id = 7;
</pre>

<h3>4. Transactions: two sessions on one database</h3>
<p>Click <strong>Transactions</strong> and <strong>Start the sessions</strong>. In session A run <code>START TRANSACTION; UPDATE book SET year = 2000 WHERE id = 1;</code>, then in session B run <code>UPDATE book SET year = 1999 WHERE id = 1;</code>: B waits for the lock. Run <code>COMMIT;</code> in A and B goes on. Try <code>ROLLBACK;</code> as well.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-ertxn04">SELECT id, title, year FROM book ORDER BY id;
</pre><pre class="codelab-setup">CREATE TABLE author (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL
);

CREATE TABLE book (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    author_id INT NOT NULL,
    year INT,
    FOREIGN KEY (author_id) REFERENCES author (id)
);

INSERT INTO author (id, name) VALUES (1, 'Ivo Andric'), (2, 'Mesa Selimovic'), (3, 'Milos Crnjanski');
INSERT INTO book (id, title, author_id, year) VALUES
    (1, 'Na Drini cuprija', 1, 1945),
    (2, 'Prokleta avlija', 1, 1954),
    (3, 'Dervis i smrt', 2, 1966),
    (4, 'Seobe', 3, 1929),
    (5, 'Tvrdjava', 2, 1970);
</pre>

<h3>5. Relational algebra</h3>
<p>Click <strong>Relational algebra</strong> and try <code>π[title](σ[year &gt; 1950](book))</code>, <code>π[name](author ⋈[author.id = book.author_id] book)</code> or <code>π[id](author) − π[author_id](book)</code>. The buttons insert the symbols; the SQL and the result are shown under the expression.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erra05">SELECT * FROM book;
</pre><pre class="codelab-setup">CREATE TABLE author (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL
);

CREATE TABLE book (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    author_id INT NOT NULL,
    year INT,
    FOREIGN KEY (author_id) REFERENCES author (id)
);

INSERT INTO author (id, name) VALUES (1, 'Ivo Andric'), (2, 'Mesa Selimovic'), (3, 'Milos Crnjanski');
INSERT INTO book (id, title, author_id, year) VALUES
    (1, 'Na Drini cuprija', 1, 1945),
    (2, 'Prokleta avlija', 1, 1954),
    (3, 'Dervis i smrt', 2, 1966),
    (4, 'Seobe', 3, 1929),
    (5, 'Tvrdjava', 2, 1970);
</pre>

<h3>6. Sample data and CSV</h3>
<p>Open <strong>Tables</strong> &rarr; <strong>ER diagram</strong>, click <strong>Data</strong> on <code>student</code>, set the number of rows and click <strong>Generate</strong>: names, e-mails, cities and dates are filled in and written as <code>INSERT INTO</code>. <strong>Import CSV</strong> turns a CSV file into a new table with its rows.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erdata06">CREATE TABLE student (
    id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(30) NOT NULL,
    last_name VARCHAR(30) NOT NULL,
    email VARCHAR(80) UNIQUE,
    city VARCHAR(40),
    born DATE
);

SELECT * FROM student;
</pre>
HTML;
}

/**
 * SQL tools demo page in Serbian.
 */
function demo_sqltools_html_sr(): string {
    return <<<'HTML'
<p>Svaki MySQL primer koji se pokreće ima ove alate: pomoć pri kucanju koja zna tabele, objašnjenja MariaDB grešaka, <strong>Korak po korak</strong>, <strong>Plan</strong>, <strong>Transakcije</strong> i <strong>Relaciona algebra</strong> u traci alata, i probne podatke na ER dijagramu.</p>

<h3>1. Pomoć pri kucanju i objašnjenja grešaka</h3>
<p>Otkucajte <code>b.</code> ili <code>a.</code> u editoru: nude se samo kolone te tabele, i za skrivene tabele. Zatim kliknite <strong>Pokreni</strong>: kolona <code>yeer</code> ne postoji, a objašnjenje ispod konzole to kaže, sa linkom na red.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erhelp01">SELECT b.title, a.name
FROM book b
JOIN author a ON a.id = b.author_id
WHERE b.yeer &gt; 1950;
</pre><pre class="codelab-setup">CREATE TABLE author (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL
);

CREATE TABLE book (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    author_id INT NOT NULL,
    year INT,
    FOREIGN KEY (author_id) REFERENCES author (id)
);

INSERT INTO author (id, name) VALUES (1, 'Ivo Andric'), (2, 'Mesa Selimovic'), (3, 'Milos Crnjanski');
INSERT INTO book (id, title, author_id, year) VALUES
    (1, 'Na Drini cuprija', 1, 1945),
    (2, 'Prokleta avlija', 1, 1954),
    (3, 'Dervis i smrt', 2, 1966),
    (4, 'Seobe', 3, 1929),
    (5, 'Tvrdjava', 2, 1970);
</pre>

<h3>2. Upit korak po korak</h3>
<p>Kliknite <strong>Korak po korak</strong>: upit se prikazuje redom kojim ga baza izračunava (FROM i JOIN, WHERE, GROUP BY sa veličinom svake grupe, HAVING i SELECT, ORDER BY, LIMIT), sa tabelom posle svakog koraka.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-ersteps02">SELECT a.name, COUNT(*) AS books, MIN(b.year) AS first
FROM book b
JOIN author a ON a.id = b.author_id
WHERE b.year &gt; 1930
GROUP BY a.name
HAVING books &gt;= 1
ORDER BY books DESC
LIMIT 2;
</pre><pre class="codelab-setup">CREATE TABLE author (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL
);

CREATE TABLE book (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    author_id INT NOT NULL,
    year INT,
    FOREIGN KEY (author_id) REFERENCES author (id)
);

INSERT INTO author (id, name) VALUES (1, 'Ivo Andric'), (2, 'Mesa Selimovic'), (3, 'Milos Crnjanski');
INSERT INTO book (id, title, author_id, year) VALUES
    (1, 'Na Drini cuprija', 1, 1945),
    (2, 'Prokleta avlija', 1, 1954),
    (3, 'Dervis i smrt', 2, 1966),
    (4, 'Seobe', 3, 1929),
    (5, 'Tvrdjava', 2, 1970);
</pre>

<h3>3. Plan i indeksi na velikoj tabeli</h3>
<p>Kod pravi tabelu od 100000 redova. Kliknite <strong>Plan</strong>: MariaDB čita svaki red da bi našla grad 7. Uklonite <code>--</code> ispred <code>CREATE INDEX</code> i ponovo kliknite <strong>Plan</strong>: sada se redovi nalaze preko indeksa.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erplan03">CREATE TABLE measurement AS
SELECT seq AS id, seq % 100 AS city_id, ROUND(RAND(seq) * 1000) AS value
FROM seq_1_to_100000;
-- Plan cita svaki red. Uklonite -- iz sledeceg reda i ponovo kliknite Plan.
-- CREATE INDEX ix_city ON measurement (city_id);
SELECT COUNT(*) AS readings, AVG(value) AS average
FROM measurement
WHERE city_id = 7;
</pre>

<h3>4. Transakcije: dve sesije nad istom bazom</h3>
<p>Kliknite <strong>Transakcije</strong> i <strong>Pokreni sesije</strong>. U sesiji A izvršite <code>START TRANSACTION; UPDATE book SET year = 2000 WHERE id = 1;</code>, zatim u sesiji B <code>UPDATE book SET year = 1999 WHERE id = 1;</code>: B čeka na zaključavanje. Izvršite <code>COMMIT;</code> u A i B nastavlja. Probajte i <code>ROLLBACK;</code>.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-ertxn04">SELECT id, title, year FROM book ORDER BY id;
</pre><pre class="codelab-setup">CREATE TABLE author (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL
);

CREATE TABLE book (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    author_id INT NOT NULL,
    year INT,
    FOREIGN KEY (author_id) REFERENCES author (id)
);

INSERT INTO author (id, name) VALUES (1, 'Ivo Andric'), (2, 'Mesa Selimovic'), (3, 'Milos Crnjanski');
INSERT INTO book (id, title, author_id, year) VALUES
    (1, 'Na Drini cuprija', 1, 1945),
    (2, 'Prokleta avlija', 1, 1954),
    (3, 'Dervis i smrt', 2, 1966),
    (4, 'Seobe', 3, 1929),
    (5, 'Tvrdjava', 2, 1970);
</pre>

<h3>5. Relaciona algebra</h3>
<p>Kliknite <strong>Relaciona algebra</strong> i probajte <code>π[title](σ[year &gt; 1950](book))</code>, <code>π[name](author ⋈[author.id = book.author_id] book)</code> ili <code>π[id](author) − π[author_id](book)</code>. Dugmad ubacuju simbole; SQL i rezultat se prikazuju ispod izraza.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erra05">SELECT * FROM book;
</pre><pre class="codelab-setup">CREATE TABLE author (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL
);

CREATE TABLE book (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    author_id INT NOT NULL,
    year INT,
    FOREIGN KEY (author_id) REFERENCES author (id)
);

INSERT INTO author (id, name) VALUES (1, 'Ivo Andric'), (2, 'Mesa Selimovic'), (3, 'Milos Crnjanski');
INSERT INTO book (id, title, author_id, year) VALUES
    (1, 'Na Drini cuprija', 1, 1945),
    (2, 'Prokleta avlija', 1, 1954),
    (3, 'Dervis i smrt', 2, 1966),
    (4, 'Seobe', 3, 1929),
    (5, 'Tvrdjava', 2, 1970);
</pre>

<h3>6. Probni podaci i CSV</h3>
<p>Otvorite <strong>Tabele</strong> &rarr; <strong>ER dijagram</strong>, kliknite <strong>Data</strong> na tabeli <code>student</code>, upišite broj redova i kliknite <strong>Generiši</strong>: imena, e-adrese, gradovi i datumi se popunjavaju i upisuju kao <code>INSERT INTO</code>. <strong>Uvezi CSV</strong> pretvara CSV fajl u novu tabelu sa njenim redovima.</p>

<pre class="codelab codelab-lang-mysql codelab-run codelab-id-erdata06">CREATE TABLE student (
    id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(30) NOT NULL,
    last_name VARCHAR(30) NOT NULL,
    email VARCHAR(80) UNIQUE,
    city VARCHAR(40),
    born DATE
);

SELECT * FROM student;
</pre>
HTML;
}
/**
 * Ensures page 23 (trees and graphs in the memory view) exists in section 1.
 */
function demo_ensure_memgraph(int $courseid, string $lang): void {
    global $DB, $CFG;
    require_once($CFG->dirroot . '/course/modlib.php');

    $title = ($lang === 'en')
        ? '23. Trees and graphs in the memory view'
        : '23. Stabla i grafovi u prikazu memorije';
    $content = ($lang === 'en') ? demo_memgraph_html_en() : demo_memgraph_html_sr();

    $page = $DB->get_record_select('page', "course = ? AND name LIKE ?", [$courseid, '23. %']);
    if ($page) {
        $page->name = $title;
        $page->content = $content;
        $page->timemodified = time();
        $DB->update_record('page', $page);
        echo "Updated trees and graphs page in course {$courseid} ({$lang})\n";
        return;
    }
    $moduleinfo = (object) [
        'modulename' => 'page',
        'module' => $DB->get_field('modules', 'id', ['name' => 'page'], MUST_EXIST),
        'course' => $courseid,
        'section' => 1,
        'visible' => 1,
        'visibleoncoursepage' => 1,
        'name' => $title,
        'intro' => '',
        'introformat' => FORMAT_HTML,
        'content' => $content,
        'contentformat' => FORMAT_HTML,
        'display' => 5,
        'printintro' => 0,
        'printlastmodified' => 0,
    ];
    add_moduleinfo($moduleinfo, get_course($courseid));
    echo "Added trees and graphs page in course {$courseid} ({$lang})\n";
}

/**
 * Trees and graphs demo page in English.
 */
function demo_memgraph_html_en(): string {
    return <<<'HTML'
<p>Click <strong>Step</strong> on an example and open <strong>Memory</strong> under the debugger. Objects with <code>left</code> and <code>right</code> are drawn as a binary tree, and a variable named <code>adj</code>, <code>graph</code> or <code>g</code> as a graph: nodes that changed in the last step are green, nodes that variables point to or name (<code>u</code>, <code>v</code>, <code>cur</code>) are outlined, visited nodes are filled and distances are written under the nodes.</p>

<h3>1. A binary search tree in Python</h3>
<p>Step through the inserts and watch the tree grow. At the end <code>cur</code> walks down the left side to the smallest value; its node is outlined, with an arrow from the variable.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mgbst01">class Node:
    def __init__(self, val):
        self.val = val
        self.left = None
        self.right = None


def insert(root, val):
    if root is None:
        return Node(val)
    if val &lt; root.val:
        root.left = insert(root.left, val)
    else:
        root.right = insert(root.right, val)
    return root


root = None
for x in [8, 3, 10, 1, 6, 14, 4, 7, 13]:
    root = insert(root, x)

cur = root
while cur.left is not None:
    cur = cur.left
print("smallest:", cur.val)
</pre>

<h3>2. Breadth-first search on an adjacency list</h3>
<p><code>adj</code> is drawn as an undirected graph. Under each node is its distance from the start, the visited nodes are filled, and <code>u</code> and <code>v</code> show the edge being looked at.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mgbfs02">from collections import deque

adj = [[1, 2], [0, 3, 4], [0, 5], [1], [1, 5], [2, 4]]
dist = [-1] * len(adj)
visited = [False] * len(adj)

start = 0
dist[start] = 0
visited[start] = True
queue = deque([start])
while queue:
    u = queue.popleft()
    for v in adj[u]:
        if not visited[v]:
            visited[v] = True
            dist[v] = dist[u] + 1
            queue.append(v)

print(dist)
</pre>

<h3>3. Dijkstra on a directed graph with weights</h3>
<p>Pairs <code>(v, weight)</code> in <code>graph</code> make a directed graph with the weights on its arrows. The distances under the nodes go down as shorter paths are found.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mgdij03">import heapq

INF = float('inf')
# graph[u] = list of (v, weight): a directed graph with weights
graph = [[(1, 4), (2, 1)], [(3, 1)], [(1, 2), (3, 5)], []]
dist = [INF] * len(graph)
dist[0] = 0
heap = [(0, 0)]
done = [False] * len(graph)
while heap:
    d, u = heapq.heappop(heap)
    if done[u]:
        continue
    done[u] = True
    for v, w in graph[u]:
        if d + w &lt; dist[v]:
            dist[v] = d + w
            heapq.heappush(heap, (dist[v], v))

print(dist)
</pre>

<h3>4. An adjacency matrix: Table or Graph</h3>
<p>The square matrix <code>w</code> is shown as a table with a heat map first. Click <strong>Graph</strong> above it: <code>INF</code> and 0 are no edge, the other numbers are the weights. The choice stays for the next steps.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mgfloyd4">INF = 10**9
w = [
    [0, 3, INF, 7],
    [8, 0, 2, INF],
    [5, INF, 0, 1],
    [2, INF, INF, 0],
]
n = len(w)
d = [row[:] for row in w]
for k in range(n):
    for i in range(n):
        for j in range(n):
            if d[i][k] + d[k][j] &lt; d[i][j]:
                d[i][j] = d[i][k] + d[k][j]

for row in d:
    print(row)
</pre>

<h3>5. A tree of C structs</h3>
<p>In C the pointers <code>left</code> and <code>right</code> are followed through the heap, so the structs made with <code>malloc</code> are drawn as the same tree. <code>NULL</code> children are the small dots.</p>

<pre class="codelab codelab-lang-c codelab-run codelab-id-mgctree5">#include &lt;stdio.h&gt;
#include &lt;stdlib.h&gt;

struct Node {
    int val;
    struct Node *left;
    struct Node *right;
};

struct Node *newNode(int val) {
    struct Node *n = malloc(sizeof(struct Node));
    n-&gt;val = val;
    n-&gt;left = NULL;
    n-&gt;right = NULL;
    return n;
}

struct Node *insert(struct Node *root, int val) {
    if (root == NULL) {
        return newNode(val);
    }
    if (val &lt; root-&gt;val) {
        root-&gt;left = insert(root-&gt;left, val);
    } else {
        root-&gt;right = insert(root-&gt;right, val);
    }
    return root;
}

int main(void) {
    int values[] = {50, 30, 70, 20, 40, 60, 80};
    struct Node *root = NULL;
    for (int i = 0; i &lt; 7; i++) {
        root = insert(root, values[i]);
    }
    printf("root: %d\n", root-&gt;val);
    return 0;
}
</pre>

<h3>6. Depth-first search on a dict</h3>
<p>A dict of lists of its keys is a graph too. <code>seen</code> fills the visited nodes and <code>node</code> and <code>nxt</code> name the current edge, also in the recursive calls.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mgdfs06">graph = {
    'A': ['B', 'C'],
    'B': ['D'],
    'C': ['D', 'E'],
    'D': ['F'],
    'E': ['F'],
    'F': [],
}
seen = set()
order = []


def dfs(node):
    seen.add(node)
    order.append(node)
    for nxt in graph[node]:
        if nxt not in seen:
            dfs(nxt)


dfs('A')
print(order)
</pre>
HTML;
}

/**
 * Trees and graphs demo page in Serbian.
 */
function demo_memgraph_html_sr(): string {
    return <<<'HTML'
<p>Kliknite <strong>Korak</strong> na primeru i otvorite <strong>Memorija</strong> ispod debagera. Objekti sa poljima <code>left</code> i <code>right</code> crtaju se kao binarno stablo, a promenljiva sa imenom <code>adj</code>, <code>graph</code> ili <code>g</code> kao graf: čvorovi promenjeni u poslednjem koraku su zeleni, čvorovi na koje promenljive pokazuju ili ih imenuju (<code>u</code>, <code>v</code>, <code>cur</code>) su uokvireni, posećeni čvorovi su popunjeni, a udaljenosti su ispisane ispod čvorova.</p>

<h3>1. Binarno stablo pretrage u Pythonu</h3>
<p>Prođite korak po korak kroz umetanja i gledajte kako stablo raste. Na kraju <code>cur</code> ide niz levu stranu do najmanje vrednosti; njegov čvor je uokviren, sa strelicom od promenljive.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mgbst01">class Node:
    def __init__(self, val):
        self.val = val
        self.left = None
        self.right = None


def insert(root, val):
    if root is None:
        return Node(val)
    if val &lt; root.val:
        root.left = insert(root.left, val)
    else:
        root.right = insert(root.right, val)
    return root


root = None
for x in [8, 3, 10, 1, 6, 14, 4, 7, 13]:
    root = insert(root, x)

cur = root
while cur.left is not None:
    cur = cur.left
print("smallest:", cur.val)
</pre>

<h3>2. Pretraga u širinu na listi susedstva</h3>
<p><code>adj</code> se crta kao neusmeren graf. Ispod svakog čvora je njegova udaljenost od početka, posećeni čvorovi su popunjeni, a <code>u</code> i <code>v</code> pokazuju granu koja se gleda.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mgbfs02">from collections import deque

adj = [[1, 2], [0, 3, 4], [0, 5], [1], [1, 5], [2, 4]]
dist = [-1] * len(adj)
visited = [False] * len(adj)

start = 0
dist[start] = 0
visited[start] = True
queue = deque([start])
while queue:
    u = queue.popleft()
    for v in adj[u]:
        if not visited[v]:
            visited[v] = True
            dist[v] = dist[u] + 1
            queue.append(v)

print(dist)
</pre>

<h3>3. Dijkstra na usmerenom grafu sa težinama</h3>
<p>Parovi <code>(v, težina)</code> u <code>graph</code> daju usmeren graf sa težinama na strelicama. Udaljenosti ispod čvorova se smanjuju kako se nalaze kraći putevi.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mgdij03">import heapq

INF = float('inf')
# graph[u] = list of (v, weight): a directed graph with weights
graph = [[(1, 4), (2, 1)], [(3, 1)], [(1, 2), (3, 5)], []]
dist = [INF] * len(graph)
dist[0] = 0
heap = [(0, 0)]
done = [False] * len(graph)
while heap:
    d, u = heapq.heappop(heap)
    if done[u]:
        continue
    done[u] = True
    for v, w in graph[u]:
        if d + w &lt; dist[v]:
            dist[v] = d + w
            heapq.heappush(heap, (dist[v], v))

print(dist)
</pre>

<h3>4. Matrica susedstva: Tabela ili Graf</h3>
<p>Kvadratna matrica <code>w</code> se prvo prikazuje kao tabela sa toplotnom mapom. Kliknite <strong>Graf</strong> iznad nje: <code>INF</code> i 0 nisu grana, ostali brojevi su težine. Izbor ostaje i za sledeće korake.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mgfloyd4">INF = 10**9
w = [
    [0, 3, INF, 7],
    [8, 0, 2, INF],
    [5, INF, 0, 1],
    [2, INF, INF, 0],
]
n = len(w)
d = [row[:] for row in w]
for k in range(n):
    for i in range(n):
        for j in range(n):
            if d[i][k] + d[k][j] &lt; d[i][j]:
                d[i][j] = d[i][k] + d[k][j]

for row in d:
    print(row)
</pre>

<h3>5. Stablo C struktura</h3>
<p>U C-u se pokazivači <code>left</code> i <code>right</code> prate kroz hip, pa se strukture napravljene sa <code>malloc</code> crtaju kao isto stablo. Deca <code>NULL</code> su male tačke.</p>

<pre class="codelab codelab-lang-c codelab-run codelab-id-mgctree5">#include &lt;stdio.h&gt;
#include &lt;stdlib.h&gt;

struct Node {
    int val;
    struct Node *left;
    struct Node *right;
};

struct Node *newNode(int val) {
    struct Node *n = malloc(sizeof(struct Node));
    n-&gt;val = val;
    n-&gt;left = NULL;
    n-&gt;right = NULL;
    return n;
}

struct Node *insert(struct Node *root, int val) {
    if (root == NULL) {
        return newNode(val);
    }
    if (val &lt; root-&gt;val) {
        root-&gt;left = insert(root-&gt;left, val);
    } else {
        root-&gt;right = insert(root-&gt;right, val);
    }
    return root;
}

int main(void) {
    int values[] = {50, 30, 70, 20, 40, 60, 80};
    struct Node *root = NULL;
    for (int i = 0; i &lt; 7; i++) {
        root = insert(root, values[i]);
    }
    printf("root: %d\n", root-&gt;val);
    return 0;
}
</pre>

<h3>6. Pretraga u dubinu na rečniku</h3>
<p>Rečnik lista svojih ključeva je takođe graf. <code>seen</code> popunjava posećene čvorove, a <code>node</code> i <code>nxt</code> imenuju trenutnu granu, i u rekurzivnim pozivima.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mgdfs06">graph = {
    'A': ['B', 'C'],
    'B': ['D'],
    'C': ['D', 'E'],
    'D': ['F'],
    'E': ['F'],
    'F': [],
}
seen = set()
order = []


def dfs(node):
    seen.add(node)
    order.append(node)
    for nxt in graph[node]:
        if nxt not in seen:
            dfs(nxt)


dfs('A')
print(order)
</pre>
HTML;
}
/**
 * Ensures page 24 exists in section 1.
 */
function demo_ensure_matplotlib(int $courseid, string $lang): void {
    global $DB, $CFG;
    require_once($CFG->dirroot . '/course/modlib.php');

    $title = ($lang === 'en')
        ? '24. Charts with matplotlib in the browser'
        : '24. Grafici sa matplotlib u pregledaču';
    $content = ($lang === 'en') ? demo_matplotlib_html_en() : demo_matplotlib_html_sr();

    $page = $DB->get_record_select('page', "course = ? AND name LIKE ?", [$courseid, '24. %']);
    if ($page) {
        $page->name = $title;
        $page->content = $content;
        $page->timemodified = time();
        $DB->update_record('page', $page);
        echo "Updated page 24 in course {$courseid} ({$lang})\n";
        return;
    }
    $moduleinfo = (object) [
        'modulename' => 'page',
        'module' => $DB->get_field('modules', 'id', ['name' => 'page'], MUST_EXIST),
        'course' => $courseid,
        'section' => 1,
        'visible' => 1,
        'visibleoncoursepage' => 1,
        'name' => $title,
        'intro' => '',
        'introformat' => FORMAT_HTML,
        'content' => $content,
        'contentformat' => FORMAT_HTML,
        'display' => 5,
        'printintro' => 0,
        'printlastmodified' => 0,
    ];
    add_moduleinfo($moduleinfo, get_course($courseid));
    echo "Added page 24 in course {$courseid} ({$lang})\n";
}

/**
 * Demo page 24 in English.
 */
function demo_matplotlib_html_en(): string {
    return <<<'HTML'
<p>Python examples that import <code>matplotlib</code>, <code>numpy</code> or <code>pandas</code> load them in the browser the first time (a few seconds), with no server. Each <code>plt.show()</code> shows the chart under the console, with its title and the buttons <strong>Download SVG</strong> and <strong>Download PNG</strong>.</p>

<h3>1. A line chart</h3>
<p>Click <strong>Run</strong>: two curves with a legend and a grid.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mplline1">import matplotlib.pyplot as plt

x = list(range(0, 11))
squares = [n * n for n in x]
cubes = [n ** 3 / 10 for n in x]

plt.plot(x, squares, marker="o", label="n^2")
plt.plot(x, cubes, marker="s", label="n^3 / 10")
plt.title("Growth of n^2 and n^3")
plt.xlabel("n")
plt.legend()
plt.grid(True)
plt.show()
</pre>

<h3>2. numpy and a bar chart</h3>
<p>numpy simulates 600 rolls of a die; the dashed line is the expected count.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mplbars2">import numpy as np
import matplotlib.pyplot as plt

rng = np.random.default_rng(7)
rolls = rng.integers(1, 7, size=600)
faces, counts = np.unique(rolls, return_counts=True)

plt.bar(faces, counts, color="#4c78a8")
plt.axhline(100, color="red", linestyle="--", label="expected")
plt.title("600 rolls of a die")
plt.xlabel("face")
plt.ylabel("count")
plt.legend()
plt.show()
</pre>

<h3>3. Two figures</h3>
<p>Each <code>plt.figure()</code> and <code>plt.show()</code> makes its own chart.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mpltwo03">import math
import matplotlib.pyplot as plt

xs = [i / 10 for i in range(0, 63)]

plt.figure()
plt.plot(xs, [math.sin(x) for x in xs])
plt.title("sin(x)")
plt.show()

plt.figure()
plt.plot(xs, [math.cos(x) for x in xs], color="green")
plt.title("cos(x)")
plt.show()
</pre>

<h3>4. Without plt.show()</h3>
<p>A figure that is still open at the end of the program is shown too.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mplpie04">import matplotlib.pyplot as plt

grades = {"5": 12, "4": 9, "3": 6, "2": 3}
plt.pie(grades.values(), labels=grades.keys(), autopct="%1.0f%%")
plt.title("Grades in the class")
# No plt.show(): the chart is still shown at the end.
</pre>

<h3>5. Charts while stepping</h3>
<p>Click <strong>Step</strong> and then <strong>Step over</strong> through the loop: each <code>plt.show()</code> adds the chart of that pass, so you see bubble sort at work.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mplstep5">import matplotlib.pyplot as plt

values = [5, 3, 8, 1, 9, 2]
for i in range(len(values)):
    for j in range(len(values) - 1 - i):
        if values[j] &gt; values[j + 1]:
            values[j], values[j + 1] = values[j + 1], values[j]
    plt.bar(range(len(values)), values)
    plt.title(f"Bubble sort, pass {i + 1}")
    plt.show()
</pre>
HTML;
}

/**
 * Demo page 24 in Serbian.
 */
function demo_matplotlib_html_sr(): string {
    return <<<'HTML'
<p>Python primeri koji uvoze <code>matplotlib</code>, <code>numpy</code> ili <code>pandas</code> učitavaju ih u pregledaču prvi put (nekoliko sekundi), bez servera. Svaki <code>plt.show()</code> prikazuje grafik ispod konzole, sa naslovom i dugmadima <strong>Preuzmi SVG</strong> i <strong>Preuzmi PNG</strong>.</p>

<h3>1. Linijski grafik</h3>
<p>Kliknite <strong>Pokreni</strong>: dve krive sa legendom i mrežom.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mplline1">import matplotlib.pyplot as plt

x = list(range(0, 11))
squares = [n * n for n in x]
cubes = [n ** 3 / 10 for n in x]

plt.plot(x, squares, marker="o", label="n^2")
plt.plot(x, cubes, marker="s", label="n^3 / 10")
plt.title("Growth of n^2 and n^3")
plt.xlabel("n")
plt.legend()
plt.grid(True)
plt.show()
</pre>

<h3>2. numpy i stubičasti grafik</h3>
<p>numpy simulira 600 bacanja kocke; isprekidana linija je očekivani broj.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mplbars2">import numpy as np
import matplotlib.pyplot as plt

rng = np.random.default_rng(7)
rolls = rng.integers(1, 7, size=600)
faces, counts = np.unique(rolls, return_counts=True)

plt.bar(faces, counts, color="#4c78a8")
plt.axhline(100, color="red", linestyle="--", label="expected")
plt.title("600 rolls of a die")
plt.xlabel("face")
plt.ylabel("count")
plt.legend()
plt.show()
</pre>

<h3>3. Dve slike</h3>
<p>Svaki <code>plt.figure()</code> i <code>plt.show()</code> daje svoj grafik.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mpltwo03">import math
import matplotlib.pyplot as plt

xs = [i / 10 for i in range(0, 63)]

plt.figure()
plt.plot(xs, [math.sin(x) for x in xs])
plt.title("sin(x)")
plt.show()

plt.figure()
plt.plot(xs, [math.cos(x) for x in xs], color="green")
plt.title("cos(x)")
plt.show()
</pre>

<h3>4. Bez plt.show()</h3>
<p>Slika koja je otvorena na kraju programa takođe se prikazuje.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mplpie04">import matplotlib.pyplot as plt

grades = {"5": 12, "4": 9, "3": 6, "2": 3}
plt.pie(grades.values(), labels=grades.keys(), autopct="%1.0f%%")
plt.title("Grades in the class")
# No plt.show(): the chart is still shown at the end.
</pre>

<h3>5. Grafici dok se ide korak po korak</h3>
<p>Kliknite <strong>Korak</strong>, pa <strong>Preskoči</strong> kroz petlju: svaki <code>plt.show()</code> dodaje grafik tog prolaza, pa se vidi kako radi sortiranje mehurom.</p>

<pre class="codelab codelab-lang-python codelab-run codelab-id-mplstep5">import matplotlib.pyplot as plt

values = [5, 3, 8, 1, 9, 2]
for i in range(len(values)):
    for j in range(len(values) - 1 - i):
        if values[j] &gt; values[j + 1]:
            values[j], values[j + 1] = values[j + 1], values[j]
    plt.bar(range(len(values)), values)
    plt.title(f"Bubble sort, pass {i + 1}")
    plt.show()
</pre>
HTML;
}
/**
 * Ensures the quiz with an HTML/CSS/JS question graded in jsdom (qtype_codelab 1.24) exists in section 1.
 */
function demo_ensure_webquiz(int $courseid, string $lang): void {
    global $DB, $CFG;
    require_once($CFG->dirroot . '/mod/quiz/locallib.php');
    require_once($CFG->libdir . '/testing/generator/lib.php');
    require_once($CFG->dirroot . '/question/engine/bank.php');
    $en = $lang === 'en';
    $name = $en ? '25. Quiz: an HTML / CSS / JS page graded with assertions'
        : '25. Kviz: HTML / CSS / JS stranica ocenjena asercijama';
    if ($DB->record_exists_select('quiz', 'course = ? AND name LIKE ?', [$courseid, '25. %'])) {
        echo "Web quiz exists in course {$courseid} ({$lang})\n";
        return;
    }
    if (!\core_component::get_component_directory('qtype_codelab')) {
        return;
    }
    \core\session\manager::set_user(get_admin());
    $gen = new testing_data_generator();
    $quiz = $gen->get_plugin_generator('mod_quiz')->create_instance(['course' => $courseid, 'name' => $name,
        'grade' => 10, 'sumgrades' => 1, 'preferredbehaviour' => 'interactive', 'section' => 1,
        'intro' => $en ? '<p>The page is checked in jsdom on CodeLab Cloud: Run shows it, Run the tests checks the visible '
            . 'tests, Check grades all of them (one is hidden).</p>'
            : '<p>Stranica se proverava u jsdom-u na CodeLab Cloud-u: Pokreni je prikazuje, Pokreni testove proverava '
            . 'vidljive testove, Proveri ocenjuje sve (jedan je skriven).</p>']);
    $cm = get_coursemodule_from_instance('quiz', $quiz->id, $courseid, false, MUST_EXIST);
    $quiz->cmid = $cm->id;
    $qcontext = context_module::instance($cm->id);
    $cat = question_get_default_category($qcontext->id, true);
    $comment = $en ? 'Add a button #add and a span #count with 0' : 'Dodajte dugme #add i span #count sa 0';
    $template = "<!DOCTYPE html>\n<html>\n<head>\n  <link rel=\"stylesheet\" href=\"style.css\">\n</head>\n<body>\n"
        . '  <h1>' . ($en ? 'Counter' : 'Brojac') . "</h1>\n  <!-- {$comment} -->\n  <script src=\"app.js\"></script>\n"
        . "</body>\n</html>\n";
    $solution = str_replace("  <!-- {$comment} -->", '  <button id="add">+</button> <span id="count">0</span>', $template);
    $form = (object) [
        'category' => $cat->id . ',' . $qcontext->id, 'name' => $en ? 'Counter (HTML/CSS/JS)' : 'Brojac (HTML/CSS/JS)',
        'questiontext' => ['text' => $en
            ? '<p>Add a button with the id <code>add</code> and a <code>span</code> with the id <code>count</code> that '
                . 'shows 0. The given <code>app.js</code> counts the clicks; <code>style.css</code> styles the page. Click '
                . '<strong>Run</strong> to see the page, <strong>Run the tests</strong> to check it.</p>'
            : '<p>Dodajte dugme sa id-jem <code>add</code> i <code>span</code> sa id-jem <code>count</code> koji prikazuje '
                . '0. Dati <code>app.js</code> broji klikove; <code>style.css</code> oblikuje stranicu. Kliknite '
                . '<strong>Pokreni</strong> da vidite stranicu, <strong>Pokreni testove</strong> da je proverite.</p>',
            'format' => FORMAT_HTML, 'itemid' => 0],
        'generalfeedback' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
        'defaultmark' => 1, 'penalty' => 0.1, 'language' => 'web', 'template' => $template, 'solution' => $solution,
        'prefix' => '', 'suffix' => '', 'noassist' => 0, 'nopaste' => 0, 'showtests' => 1, 'comparison' => 'spaces',
        'tolerance' => '', 'cputime' => '', 'memorylimit' => '', 'timelimit' => '',
        'filename' => ['style.css', 'app.js'],
        'filetext' => ["body { font-family: sans-serif; }\nh1 { color: green; }\n#count { font-weight: bold; }\n",
            "let n = 0;\nconst add = document.querySelector('#add');\nadd.addEventListener('click', () => {\n"
            . "    document.querySelector('#count').textContent = String(++n);\n});\n"],
        'teststdin' => ['', '', ''], 'testexpected' => ['', '', ''],
        'testcode' => ["expect(\$('#add')).toBeTruthy();\nexpect(\$('#add').tagName).toBe('BUTTON');",
            "expect(text('#count')).toBe('0');\nexpect(style('h1').color).toBe('rgb(0, 128, 0)');",
            "click('#add'); click('#add'); click('#add');\nexpect(text('#count')).toBe('3');"],
        'testhidden' => [0, 0, 1], 'testweight' => [1, 1, 2],
    ];
    $saved = question_bank::get_qtype('codelab')->save_question((object) ['category' => $cat->id, 'qtype' => 'codelab'],
        $form);
    quiz_add_quiz_question($saved->id, $quiz);
    echo "Added web quiz in course {$courseid} ({$lang})\n";
}

/**
 * Welcome banner in section 0 of the demo course with 4-step guided tour, guide button, and language toggle.
 */
function demo_section_banner(int $courseid, int $other_courseid, string $lang): void {
    global $CFG, $DB;
    $other_url = "{$CFG->wwwroot}/course/view.php?id={$other_courseid}";

    // Locate the Guide page in this course
    $guide_btn = '';
    $guide_page = $DB->get_record_select('page', "course = ? AND (name LIKE ? OR name LIKE ?)", [$courseid, '%Guide%', '%Vodič%']);
    if ($guide_page) {
        $guide_cm = get_coursemodule_from_instance('page', $guide_page->id, $courseid);
        if ($guide_cm) {
            $guide_url = "{$CFG->wwwroot}/mod/page/view.php?id={$guide_cm->id}";
            $btn_text = ($lang === 'en') ? 'Admin &amp; Teacher Guide: CodeLab Runner →' : 'Vodič za admine i nastavnike: CodeLab Runner →';
            $guide_btn = '<a href="' . $guide_url . '" class="btn btn-sm btn-warning text-dark rounded-pill px-3 fw-bold shadow-sm" style="backdrop-filter: blur(4px);">' . $btn_text . '</a>';
        }
    }

    if ($lang === 'en') {
        $banner = '<div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden" style="background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 60%, #2563eb 100%); color: #ffffff;">'
            . '<div class="card-body p-4">'
            . '<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">'
            . '<div class="d-flex flex-wrap align-items-center gap-2">'
            . '<span class="badge bg-white bg-opacity-25 text-white px-3 py-2 rounded-pill fw-normal" style="backdrop-filter: blur(4px);">CodeLab Demo · English</span>'
            . $guide_btn
            . '</div>'
            . '<a href="' . $other_url . '" class="btn btn-sm btn-outline-light rounded-pill px-3 fw-bold" style="backdrop-filter: blur(4px);">Prebaci na srpski kurs →</a>'
            . '</div>'
            . '<h2 class="fw-bold text-white mb-2">Welcome to CodeLab for Moodle!</h2>'
            . '<p class="mb-3" style="color: rgba(255,255,255,0.9) !important; font-size: 1.05rem;">Experience runnable code in Moodle powered by the Monaco editor (VS Code). Follow this 4-step tour to test all features:</p>'
            . '<div class="row g-2 mb-3">'
            . '<div class="col-md-3 col-6"><div class="p-2 px-3 rounded-3 bg-black bg-opacity-30 h-100"><div class="fw-bold text-warning small mb-1">1. READ &amp; RUN</div><div class="small opacity-90">Open any lesson, edit code &amp; click Run</div></div></div>'
            . '<div class="col-md-3 col-6"><div class="p-2 px-3 rounded-3 bg-black bg-opacity-30 h-100"><div class="fw-bold text-info small mb-1">2. DEBUGGER</div><div class="small opacity-90">Step line-by-line in C &amp; Python with watches</div></div></div>'
            . '<div class="col-md-3 col-6"><div class="p-2 px-3 rounded-3 bg-black bg-opacity-30 h-100"><div class="fw-bold text-success small mb-1">3. SQL SANDBOX</div><div class="small opacity-90">Run live MySQL queries on library tables</div></div></div>'
            . '<div class="col-md-3 col-6"><div class="p-2 px-3 rounded-3 bg-black bg-opacity-30 h-100"><div class="fw-bold text-light small mb-1">4. QUIZZES</div><div class="small opacity-90">Take auto-graded programming tests</div></div></div>'
            . '</div>'
            . '<div class="d-flex flex-wrap align-items-center justify-content-between pt-2 border-top border-white border-opacity-25 small opacity-90">'
            . '<div><strong>Demo Accounts:</strong> <code>student</code> or <code>teacher</code> (password: <code>Demo-2026</code>) · or explore as Guest</div>'
            . '<div>Resets nightly at 03:30</div>'
            . '</div></div></div>';
    } else {
        $banner = '<div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden" style="background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 60%, #2563eb 100%); color: #ffffff;">'
            . '<div class="card-body p-4">'
            . '<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">'
            . '<div class="d-flex flex-wrap align-items-center gap-2">'
            . '<span class="badge bg-white bg-opacity-25 text-white px-3 py-2 rounded-pill fw-normal" style="backdrop-filter: blur(4px);">CodeLab Demo · Srpski</span>'
            . $guide_btn
            . '</div>'
            . '<a href="' . $other_url . '" class="btn btn-sm btn-outline-light rounded-pill px-3 fw-bold" style="backdrop-filter: blur(4px);">Switch to English Course →</a>'
            . '</div>'
            . '<h2 class="fw-bold text-white mb-2">Dobrodošli u CodeLab za Moodle!</h2>'
            . '<p class="mb-3" style="color: rgba(255,255,255,0.9) !important; font-size: 1.05rem;">Pokrećite i menjajte kod u lekcijama u VS Code Monaco editoru. Isprobajte sve funkcionalnosti u 4 koraka:</p>'
            . '<div class="row g-2 mb-3">'
            . '<div class="col-md-3 col-6"><div class="p-2 px-3 rounded-3 bg-black bg-opacity-30 h-100"><div class="fw-bold text-warning small mb-1">1. LEKCIJE I PRIMERI</div><div class="small opacity-90">Pokrenite programe u C, C#, Python i drugim jezicima</div></div></div>'
            . '<div class="col-md-3 col-6"><div class="p-2 px-3 rounded-3 bg-black bg-opacity-30 h-100"><div class="fw-bold text-info small mb-1">2. DEBAGER</div><div class="small opacity-90">Koračajte red po red kroz C i Python uz praćenje promenljivih</div></div></div>'
            . '<div class="col-md-3 col-6"><div class="p-2 px-3 rounded-3 bg-black bg-opacity-30 h-100"><div class="fw-bold text-success small mb-1">3. SQL BIBLIOTEKA</div><div class="small opacity-90">Izvršavajte MySQL upite u pravoj bazi podataka</div></div></div>'
            . '<div class="col-md-3 col-6"><div class="p-2 px-3 rounded-3 bg-black bg-opacity-30 h-100"><div class="fw-bold text-light small mb-1">4. KVIZOVI</div><div class="small opacity-90">Rešavajte zadatke sa automatskim testovima i bodovanjem</div></div></div>'
            . '</div>'
            . '<div class="d-flex flex-wrap align-items-center justify-content-between pt-2 border-top border-white border-opacity-25 small opacity-90">'
            . '<div><strong>Demo nalozi:</strong> <code>student</code> ili <code>teacher</code> (lozinka: <code>Demo-2026</code>) · ili pristupite kao Gost</div>'
            . '<div>Resetuje se svake noći u 03:30</div>'
            . '</div></div></div>';
    }
    $DB->set_field('course_sections', 'summary', $banner, ['course' => $courseid, 'section' => 0]);
    $DB->set_field('course_sections', 'summaryformat', FORMAT_HTML, ['course' => $courseid, 'section' => 0]);
}

/**
 * Fallback section banner when only one course exists.
 */
function demo_section_banner_single(int $courseid): void {
    global $DB;
    $banner = '<div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden" style="background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 60%, #2563eb 100%); color: #ffffff;">'
        . '<div class="card-body p-4">'
        . '<h2 class="fw-bold text-white mb-2">Welcome to CodeLab for Moodle!</h2>'
        . '<p class="mb-3 text-white-50">Edit and run programs in the VS Code editor, follow C and Python with a debugger, run SQL, and test automatic grading.</p>'
        . '</div></div>';
    $DB->set_field('course_sections', 'summary', $banner, ['course' => $courseid, 'section' => 0]);
    $DB->set_field('course_sections', 'summaryformat', FORMAT_HTML, ['course' => $courseid, 'section' => 0]);
}

/**
 * The shared demo accounts enrolled in the demo course.
 */
function demo_users(int $courseid): void {
    global $CFG, $DB;
    $manual = enrol_get_plugin('manual');
    $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual']);
    if (!$instance) {
        $manual->add_instance(get_course($courseid));
        $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', MUST_EXIST);
    }
    foreach (DEMO_USERS as $username => $u) {
        $user = $DB->get_record('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id]);
        if (!$user) {
            $id = user_create_user((object) [
                'username' => $username,
                'password' => DEMO_PASSWORD,
                'auth' => 'manual',
                'confirmed' => 1,
                'mnethostid' => $CFG->mnet_localhost_id,
                'firstname' => $u['firstname'],
                'lastname' => $u['lastname'],
                'email' => "{$username}@codelab.tsp.edu.rs",
                'lang' => 'en',
            ], true, false);
            $user = $DB->get_record('user', ['id' => $id], '*', MUST_EXIST);
        } else {
            update_internal_user_password($user, DEMO_PASSWORD);
        }
        $roleid = $DB->get_field('role', 'id', ['shortname' => $u['role']], MUST_EXIST);
        $manual->enrol_user($instance, $user->id, $roleid);
        echo "user {$username} enrolled in course {$courseid} as {$u['role']}\n";
    }
}

/**
 * Front page with live runnable code snippet, dual-language course cards, and quick login actions.
 */
function demo_frontpage(int $en_id, int $sr_id): void {
    global $CFG, $DB;
    $en_url = "{$CFG->wwwroot}/course/view.php?id={$en_id}";
    $sr_url = "{$CFG->wwwroot}/course/view.php?id={$sr_id}";

    // Locate guides
    $en_guide_url = "{$CFG->wwwroot}/course/view.php?id={$en_id}";
    $sr_guide_url = "{$CFG->wwwroot}/course/view.php?id={$sr_id}";
    $g_en = $DB->get_record_select('page', "course = ? AND name LIKE ?", [$en_id, '%Guide%']);
    if ($g_en) {
        $cm = get_coursemodule_from_instance('page', $g_en->id, $en_id);
        if ($cm) {
            $en_guide_url = "{$CFG->wwwroot}/mod/page/view.php?id={$cm->id}";
        }
    }
    $g_sr = $DB->get_record_select('page', "course = ? AND name LIKE ?", [$sr_id, '%Vodič%']);
    if ($g_sr) {
        $cm = get_coursemodule_from_instance('page', $g_sr->id, $sr_id);
        if ($cm) {
            $sr_guide_url = "{$CFG->wwwroot}/mod/page/view.php?id={$cm->id}";
        }
    }

    $summary = '<p>This is the demo site of the <strong>CodeLab plugins for Moodle</strong>: '
        . '<a href="https://github.com/blagojevicboban/moodle-tiny_codelab">CodeLab for TinyMCE</a> (code examples in the editor), '
        . '<a href="https://github.com/blagojevicboban/moodle-filter_codelab">CodeLab filter</a> (run and step for readers) and '
        . '<a href="https://github.com/blagojevicboban/moodle-qtype_codelab">CodeLab question type</a> (programs graded on tests). Install them from the Moodle Marketplace: <a href="https://marketplace.moodle.com/plugins/tiny_codelab">tiny_codelab</a>, <a href="https://marketplace.moodle.com/plugins/filter_codelab">filter_codelab</a> and <a href="https://marketplace.moodle.com/plugins/qtype_codelab">qtype_codelab</a>.</p>'
        . '<p>Open the demo courses as a guest, or log in with one of these accounts (password <strong>' . DEMO_PASSWORD . '</strong>):</p><ul>'
        . '<li><strong>teacher</strong>: edit the pages and the quiz questions, insert code examples</li>'
        . '<li><strong>student</strong>: run every language, step through C and Python, take the quizzes</li></ul>'
        . '<p>Courses available: <a href="' . $en_url . '"><strong>CodeLab: demo (English)</strong></a> · <a href="' . $sr_url . '"><strong>CodeLab: demo (srpski)</strong></a> · <a href="' . $en_guide_url . '"><strong>Administrator &amp; Teacher Guide</strong></a></p>'
        . '<p>Everything you change is reset every night. Serbian (Latin and Cyrillic) is also in the language menu.</p>';
    $DB->update_record('course', (object) [
        'id' => SITEID,
        'fullname' => 'CodeLab for Moodle: demo',
        'shortname' => 'CodeLab demo',
        'summary' => $summary,
        'summaryformat' => FORMAT_HTML,
    ]);

    $live_code = htmlspecialchars(
        "# Welcome to CodeLab for Moodle!\n"
        . "# Click 'Run' below to execute this code live in your browser:\n"
        . "def demo_preview():\n"
        . "    languages = ['Python', 'C', 'C++', 'Java', 'C#', 'JS', 'Pascal', 'PHP', 'SQL']\n"
        . "    print(f'CodeLab powers runnable code across {len(languages)} languages!')\n"
        . "    for idx, lang in enumerate(languages, 1):\n"
        . "        print(f'   {idx}. {lang}')\n"
        . "    print('Ready to explore? Pick a demo course below!')\n\n"
        . "demo_preview()\n",
        ENT_QUOTES
    );

    $hero = '<div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden" style="background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 50%, #2563eb 100%); color: #ffffff;">'
        . '<div class="card-body p-4 p-md-5">'
        . '<div class="row align-items-center">'
        . '<div class="col-lg-7">'
        . '<div class="d-flex flex-wrap gap-2 mb-3">'
        . '<span class="badge bg-white bg-opacity-25 text-white px-3 py-2 rounded-pill fw-normal" style="backdrop-filter: blur(4px);">Official Demo for CodeLab Plugins</span>'
        . '<span class="badge bg-info bg-opacity-25 text-white px-3 py-2 rounded-pill fw-normal">8 Languages + SQL</span>'
        . '<span class="badge bg-warning bg-opacity-25 text-white px-3 py-2 rounded-pill fw-normal">Line-by-Line Debugger</span>'
        . '<span class="badge bg-success bg-opacity-25 text-white px-3 py-2 rounded-pill fw-normal">VS Code Themes (Light/Dark/HC)</span>'
        . '<a href="' . $en_guide_url . '" class="badge bg-warning text-dark px-3 py-2 rounded-pill fw-bold text-decoration-none shadow-sm">Admin &amp; Runner Guide →</a>'
        . '</div>'
        . '<h1 class="display-6 fw-bold text-white mb-3">Runnable Code in Moodle with the VS Code Editor</h1>'
        . '<p class="lead mb-4" style="color: rgba(255,255,255,0.92) !important; font-size: 1.15rem;">Write examples in C, C++, Python, Java, C#, JavaScript, Pascal, PHP and SQL. Choose from VS Code themes (Light, Dark, High Contrast), edit and run with live stdin, step through line-by-line with a debugger, and be graded automatically in quizzes.</p>'
        . '<div class="d-flex flex-wrap gap-3 mb-2">'
        . '<a href="' . $en_url . '" class="btn btn-light btn-lg px-4 fw-bold shadow-sm" style="border-radius: 12px; color: #1e3a8a;">Open English Demo</a>'
        . '<a href="' . $sr_url . '" class="btn btn-outline-light btn-lg px-4 fw-bold shadow-sm" style="border-radius: 12px; border-width: 2px;">Otvori kurs na srpskom</a>'
        . '<a href="' . $en_guide_url . '" class="btn btn-warning text-dark btn-lg px-4 fw-bold shadow-sm" style="border-radius: 12px;">Admin &amp; Teacher Guide</a>'
        . '</div>'
        . '</div>'
        . '<div class="col-lg-5 mt-4 mt-lg-0">'
        . '<div class="p-3 bg-dark bg-opacity-75 rounded-4 shadow-lg border border-white border-opacity-10">'
        . '<div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom border-white border-opacity-10">'
        . '<div class="small fw-bold text-white">Try it live now (no login required):</div>'
        . '<span class="badge bg-success bg-opacity-50 text-white font-monospace small">VS Code Dark Theme</span>'
        . '</div>'
        . '<pre class="codelab codelab-lang-python codelab-run codelab-theme-vs-dark" style="margin:0; font-size:13px; max-height:220px;">' . $live_code . '</pre>'
        . '</div>'
        . '</div>'
        . '</div>'
        . '</div></div>'
        // Video tour (the media filter turns the link into a YouTube player).
        . '<div class="card border-0 shadow-sm rounded-4 mb-4 p-3 p-md-4">'
        . '<h4 class="fw-bold mb-1">Video tour: CodeLab for Moodle</h4>'
        . '<p class="text-muted mb-3">CodeLab in 2 minutes: live coding, the visual debugger, safe mode and auto-grading.</p>'
        . '<div class="demo-video mb-4" style="max-width: 960px;">'
        . '<a href="https://youtu.be/BUF-3pVR1Rk#d=960x540">CodeLab for Moodle: live coding studio, visual debugger and auto-grading</a>'
        . '</div>'
        . '<p class="text-muted mb-3">A full walkthrough: examples in the code editor, Run on Jobe or the runner, the debugger, flowcharts, the hosted runner and graded quiz questions.</p>'
        . '<div class="demo-video" style="max-width: 960px;">'
        . '<a href="https://youtu.be/2pegPwTl8eM#d=960x540">CodeLab for Moodle: full walkthrough (Jobe, hosted runner, flowchart and auto-grading)</a>'
        . '</div>'
        . '</div>'
        // Dual-Language Cards
        . '<div class="row g-3 mb-4 mx-0">'
        . '<div class="col-md-6">'
        . '<div class="card h-100 border-0 shadow-sm p-4 demo-course-card" style="background:#ffffff; border-left: 5px solid #2563eb !important;">'
        . '<div class="d-flex justify-content-between align-items-start mb-2">'
        . '<h4 class="fw-bold mb-0 text-primary">CodeLab: Demo (English)</h4>'
        . '<span class="badge bg-primary bg-opacity-10 text-primary px-3 py-1 rounded-pill">CODELAB-DEMO</span>'
        . '</div>'
        . '<p class="text-muted mb-3">Explore programming lessons in C, C#, Python and SQL. Includes interactive assignments, the step-by-step factorial debugger, and autograded quizzes.</p>'
        . '<a href="' . $en_url . '" class="btn btn-primary fw-bold px-4 rounded-3 align-self-start">Enter English Course →</a>'
        . '</div></div>'
        . '<div class="col-md-6">'
        . '<div class="card h-100 border-0 shadow-sm p-4 demo-course-card" style="background:#ffffff; border-left: 5px solid #059669 !important;">'
        . '<div class="d-flex justify-content-between align-items-start mb-2">'
        . '<h4 class="fw-bold mb-0 text-success">CodeLab: Demo (srpski)</h4>'
        . '<span class="badge bg-success bg-opacity-10 text-success px-3 py-1 rounded-pill">CODELAB-DEMO-SR</span>'
        . '</div>'
        . '<p class="text-muted mb-3">Kompletne lekcije i zadaci iz C i C# jezika, MySQL biblioteka baza, debager za C i Python red po red, i automatski ocenjivani kvizovi sa testovima.</p>'
        . '<a href="' . $sr_url . '" class="btn btn-success fw-bold px-4 rounded-3 align-self-start">Otvori kurs na srpskom →</a>'
        . '</div></div>'
        . '</div>'
        // Test Accounts Strip
        . '<div class="card border-0 shadow-sm rounded-4 mb-4 p-3 bg-light">'
        . '<div class="row g-2 align-items-center text-center text-md-start mx-0">'
        . '<div class="col-md-3 fw-bold text-dark">Instant Demo Access:</div>'
        . '<div class="col-md-3"><div class="p-2 px-3 bg-white rounded-3 shadow-sm border small"><strong>Guest:</strong> Run &amp; step through all code examples</div></div>'
        . '<div class="col-md-3"><div class="p-2 px-3 bg-white rounded-3 shadow-sm border small"><strong>Student:</strong> <code>student</code> / <code>Demo-2026</code></div></div>'
        . '<div class="col-md-3"><div class="p-2 px-3 bg-white rounded-3 shadow-sm border small"><strong>Teacher:</strong> <code>teacher</code> / <code>Demo-2026</code></div></div>'
        . '</div></div>'
        // 3 Plugin Cards
        . '<div class="row g-3 mb-4 mx-0">'
        . '<div class="col-md-4"><div class="card h-100 border-0 shadow-sm rounded-3 p-3"><div class="d-flex align-items-center mb-2"><h5 class="card-title mb-0 fw-bold"><a href="https://marketplace.moodle.com/plugins/tiny_codelab" target="_blank" class="text-decoration-none">tiny_codelab</a></h5></div><p class="card-text text-muted small mb-0">Insert runnable examples in any Moodle text with the code editor of VS Code: typing help, tooltips for beginners, zoom, Run on Jobe, the CodeLab runner or Python in the browser.</p><p class="small mb-0 mt-2"><a href="https://marketplace.moodle.com/plugins/tiny_codelab" target="_blank">Moodle Marketplace</a> &middot; <a href="https://github.com/blagojevicboban/moodle-tiny_codelab" target="_blank">GitHub</a></p></div></div>'
        . '<div class="col-md-4"><div class="card h-100 border-0 shadow-sm rounded-3 p-3"><div class="d-flex align-items-center mb-2"><h5 class="card-title mb-0 fw-bold"><a href="https://marketplace.moodle.com/plugins/filter_codelab" target="_blank" class="text-decoration-none">filter_codelab</a></h5></div><p class="card-text text-muted small mb-0">Turns examples into editors readers can run: input while the program runs, debugger with step back and timeline, memory view, flowcharts, complexity charts and a class view.</p><p class="small mb-0 mt-2"><a href="https://marketplace.moodle.com/plugins/filter_codelab" target="_blank">Moodle Marketplace</a> &middot; <a href="https://github.com/blagojevicboban/moodle-filter_codelab" target="_blank">GitHub</a></p></div></div>'
        . '<div class="col-md-4"><div class="card h-100 border-0 shadow-sm rounded-3 p-3"><div class="d-flex align-items-center mb-2"><h5 class="card-title mb-0 fw-bold"><a href="https://marketplace.moodle.com/plugins/qtype_codelab" target="_blank" class="text-decoration-none">qtype_codelab</a></h5></div><p class="card-text text-muted small mb-0">Programming questions graded automatically on tests: weights, hidden tests, code before and after, number and regex comparisons, SQL questions and Parsons problems.</p><p class="small mb-0 mt-2"><a href="https://marketplace.moodle.com/plugins/qtype_codelab" target="_blank">Moodle Marketplace</a> &middot; <a href="https://github.com/blagojevicboban/moodle-qtype_codelab" target="_blank">GitHub</a></p></div></div>'
        . '</div>';

    $DB->set_field('course_sections', 'summary', $hero, ['course' => SITEID, 'section' => 1]);
    $DB->set_field('course_sections', 'summaryformat', FORMAT_HTML, ['course' => SITEID, 'section' => 1]);
    set_config('numsections', 1);
    set_config('frontpage', FRONTPAGEALLCOURSELIST);
    set_config('frontpageloggedin', FRONTPAGEALLCOURSELIST);
    echo "front page done\n";
}

/**
 * Front page with a single course fallback.
 */
function demo_frontpage_single(int $courseid): void {
    global $CFG, $DB;
    $url = "{$CFG->wwwroot}/course/view.php?id={$courseid}";
    $hero = '<div class="card border-0 shadow-sm rounded-4 mb-4 p-5 text-white" style="background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);">'
        . '<h1 class="display-6 fw-bold mb-3">CodeLab for Moodle Demo</h1>'
        . '<a href="' . $url . '" class="btn btn-light btn-lg px-4 fw-bold">Open Course</a>'
        . '</div>';
    $DB->set_field('course_sections', 'summary', $hero, ['course' => SITEID, 'section' => 1]);
    $DB->set_field('course_sections', 'summaryformat', FORMAT_HTML, ['course' => SITEID, 'section' => 1]);
}

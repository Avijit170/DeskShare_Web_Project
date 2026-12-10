<?php
namespace App\Models;

use PDO;
use Exception;
use RuntimeException;
use InvalidArgumentException;
use Throwable;
use App\Core\Database;
use App\Core\Uploader;

/**
 * ClassroomRoutine — Manages university classrooms, departmental class routines,
 * and live room availability / occupancy lookup for students.
 */
class ClassroomRoutine {

    private PDO $db;
    private static bool $schemaChecked = false;

    public const DAYS = [
        'Sunday',
        'Monday',
        'Tuesday',
        'Wednesday',
        'Thursday',
        'Friday',
        'Saturday',
    ];

    public function __construct() {
        $this->db = Database::getInstance();
        $this->ensureSchema();
    }

    /**
     * Ensure classrooms and class_routines tables exist (auto-migrates existing DBs)
     * and seed sample university classrooms & departmental routines on first run.
     */
    public function ensureSchema(): void {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;

        $driver = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($driver === 'sqlite') {
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS classrooms (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    room_number TEXT NOT NULL UNIQUE,
                    building TEXT NOT NULL DEFAULT 'Main Building',
                    floor TEXT DEFAULT NULL,
                    capacity INTEGER NOT NULL DEFAULT 40,
                    room_type TEXT NOT NULL DEFAULT 'lecture',
                    facilities TEXT DEFAULT NULL,
                    status TEXT NOT NULL DEFAULT 'active',
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )
            ");
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS class_routines (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    classroom_id INTEGER NOT NULL,
                    day_of_week TEXT NOT NULL,
                    start_time TEXT NOT NULL,
                    end_time TEXT NOT NULL,
                    department TEXT NOT NULL,
                    batch TEXT NOT NULL,
                    course_code TEXT NOT NULL,
                    course_title TEXT NOT NULL,
                    instructor_name TEXT NOT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (classroom_id) REFERENCES classrooms(id) ON DELETE CASCADE
                )
            ");
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS routine_imports (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    original_filename TEXT NOT NULL,
                    stored_filename TEXT NOT NULL,
                    department_hint TEXT DEFAULT NULL,
                    batch_hint TEXT DEFAULT NULL,
                    ai_mode TEXT NOT NULL DEFAULT 'built-in',
                    classrooms_created INTEGER NOT NULL DEFAULT 0,
                    routines_merged INTEGER NOT NULL DEFAULT 0,
                    routines_skipped INTEGER NOT NULL DEFAULT 0,
                    uploaded_by INTEGER DEFAULT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )
            ");
        } else {
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS classrooms (
                    id          INT           AUTO_INCREMENT PRIMARY KEY,
                    room_number VARCHAR(50)   NOT NULL UNIQUE,
                    building    VARCHAR(100)  NOT NULL DEFAULT 'Main Building',
                    floor       VARCHAR(30)   DEFAULT NULL,
                    capacity    INT           NOT NULL DEFAULT 40,
                    room_type   ENUM('lecture','lab','seminar') NOT NULL DEFAULT 'lecture',
                    facilities  TEXT          DEFAULT NULL,
                    status      ENUM('active','maintenance') NOT NULL DEFAULT 'active',
                    created_at  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS class_routines (
                    id              INT          AUTO_INCREMENT PRIMARY KEY,
                    classroom_id    INT          NOT NULL,
                    day_of_week     ENUM('Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday') NOT NULL,
                    start_time      TIME         NOT NULL,
                    end_time        TIME         NOT NULL,
                    department      VARCHAR(100) NOT NULL,
                    batch           VARCHAR(60)  NOT NULL,
                    course_code     VARCHAR(40)  NOT NULL,
                    course_title    VARCHAR(150) NOT NULL,
                    instructor_name VARCHAR(120) NOT NULL,
                    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_routine_lookup (classroom_id, day_of_week, start_time, end_time),
                    INDEX idx_dept_batch (department, batch),
                    CONSTRAINT fk_cr_classroom FOREIGN KEY (classroom_id) REFERENCES classrooms(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS routine_imports (
                    id                 INT          AUTO_INCREMENT PRIMARY KEY,
                    original_filename  VARCHAR(255) NOT NULL,
                    stored_filename    VARCHAR(255) NOT NULL,
                    department_hint    VARCHAR(100) DEFAULT NULL,
                    batch_hint         VARCHAR(60)  DEFAULT NULL,
                    ai_mode            VARCHAR(40)  NOT NULL DEFAULT 'built-in',
                    classrooms_created INT          NOT NULL DEFAULT 0,
                    routines_merged    INT          NOT NULL DEFAULT 0,
                    routines_skipped   INT          NOT NULL DEFAULT 0,
                    uploaded_by        INT          DEFAULT NULL,
                    created_at         TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    CONSTRAINT fk_ri_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }

        // Seed sample classrooms & routines if empty
        $count = (int) $this->db->query("SELECT COUNT(*) FROM classrooms")->fetchColumn();
        if ($count === 0) {
            $this->seedDefaults();
        }
    }

    /**
     * Seed realistic university classrooms and departmental routines.
     */
    private function seedDefaults(): void {
        $rooms = [
            ['Room 301',  'Academic Building', '3rd Floor', 45, 'lecture', 'Projector, AC, Whiteboard'],
            ['Room 302',  'Academic Building', '3rd Floor', 45, 'lecture', 'Projector, AC, Whiteboard'],
            ['SWE Lab 1', 'Engineering Wing',  '2nd Floor', 36, 'lab',     '36 Desktops, Smart Board, AC'],
            ['CSE Lab 2', 'Engineering Wing',  '2nd Floor', 40, 'lab',     '40 Desktops, Projector, AC'],
            ['Gallery 401', 'Academic Building', '4th Floor', 80, 'seminar', 'Sound System, Dual Projector, AC'],
        ];

        $roomIds = [];
        $insRoom = $this->db->prepare(
            "INSERT INTO classrooms (room_number, building, floor, capacity, room_type, facilities, status)
             VALUES (?, ?, ?, ?, ?, ?, 'active')"
        );
        foreach ($rooms as $r) {
            $insRoom->execute($r);
            $roomIds[$r[0]] = (int) $this->db->lastInsertId();
        }

        $routines = [
            [$roomIds['Room 301'],    'Sunday',    '09:00:00', '10:30:00', 'SWE', 'Batch 33', 'SWE 311', 'Software Architecture & Design', 'Dr. Rahman'],
            [$roomIds['Room 301'],    'Sunday',    '11:00:00', '12:30:00', 'SWE', 'Batch 34', 'SWE 215', 'Object Oriented Programming',   'Ms. Nusrat Jahan'],
            [$roomIds['SWE Lab 1'],   'Sunday',    '14:00:00', '16:00:00', 'SWE', 'Batch 33', 'SWE 312', 'Web Engineering Lab',            'Mr. Tanvir Ahmed'],
            [$roomIds['Room 302'],    'Monday',    '09:00:00', '10:30:00', 'CSE', 'Batch 58', 'CSE 301', 'Database Management Systems',    'Mr. Karim Uddin'],
            [$roomIds['CSE Lab 2'],   'Monday',    '11:00:00', '13:00:00', 'CSE', 'Batch 59', 'CSE 204', 'Data Structures Lab',            'Ms. Farhana Islam'],
            [$roomIds['Gallery 401'], 'Tuesday',   '10:00:00', '11:30:00', 'BBA', 'Batch 44', 'BBA 201', 'Principles of Management',       'Dr. Mahbub Alam'],
            [$roomIds['Room 301'],    'Wednesday', '09:30:00', '11:00:00', 'SWE', 'Batch 35', 'SWE 121', 'Structured Programming',         'Mr. Tanvir Ahmed'],
            [$roomIds['SWE Lab 1'],   'Thursday',  '11:00:00', '13:00:00', 'SWE', 'Batch 33', 'SWE 324', 'Software Testing & QA Lab',      'Dr. Rahman'],
        ];

        $insRoutine = $this->db->prepare(
            "INSERT INTO class_routines
             (classroom_id, day_of_week, start_time, end_time, department, batch, course_code, course_title, instructor_name)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        foreach ($routines as $rt) {
            $insRoutine->execute($rt);
        }
    }

    // ── Classroom CRUD ────────────────────────────────────────────────────────

    public function getAllClassrooms(bool $activeOnly = false): array {
        $sql = "SELECT * FROM classrooms";
        if ($activeOnly) {
            $sql .= " WHERE status = 'active'";
        }
        $sql .= " ORDER BY room_number ASC";
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getClassroomById(int $id): ?array {
        $stmt = $this->db->prepare("SELECT * FROM classrooms WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function createClassroom(array $data): int {
        $roomNumber = trim((string) ($data['room_number'] ?? ''));
        if ($roomNumber === '') {
            throw new InvalidArgumentException('Room number / name is required.');
        }

        $dup = $this->db->prepare("SELECT id FROM classrooms WHERE room_number = ?");
        $dup->execute([$roomNumber]);
        if ($dup->fetch()) {
            throw new RuntimeException("Classroom '{$roomNumber}' already exists.");
        }

        $roomType = in_array($data['room_type'] ?? '', ['lecture', 'lab', 'seminar'], true)
            ? $data['room_type'] : 'lecture';
        $status = in_array($data['status'] ?? '', ['active', 'maintenance'], true)
            ? $data['status'] : 'active';

        $stmt = $this->db->prepare(
            "INSERT INTO classrooms (room_number, building, floor, capacity, room_type, facilities, status)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $roomNumber,
            trim((string) ($data['building'] ?? 'Main Building')) ?: 'Main Building',
            ($f = trim((string) ($data['floor'] ?? ''))) !== '' ? $f : null,
            max(1, (int) ($data['capacity'] ?? 40)),
            $roomType,
            ($fac = trim((string) ($data['facilities'] ?? ''))) !== '' ? $fac : null,
            $status,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function updateClassroom(int $id, array $data): bool {
        $roomNumber = trim((string) ($data['room_number'] ?? ''));
        if ($roomNumber === '') {
            throw new InvalidArgumentException('Room number / name is required.');
        }

        $dup = $this->db->prepare("SELECT id FROM classrooms WHERE room_number = ? AND id != ?");
        $dup->execute([$roomNumber, $id]);
        if ($dup->fetch()) {
            throw new RuntimeException("Another classroom with '{$roomNumber}' already exists.");
        }

        $roomType = in_array($data['room_type'] ?? '', ['lecture', 'lab', 'seminar'], true)
            ? $data['room_type'] : 'lecture';
        $status = in_array($data['status'] ?? '', ['active', 'maintenance'], true)
            ? $data['status'] : 'active';

        $stmt = $this->db->prepare(
            "UPDATE classrooms
             SET room_number = ?, building = ?, floor = ?, capacity = ?, room_type = ?, facilities = ?, status = ?
             WHERE id = ?"
        );
        return $stmt->execute([
            $roomNumber,
            trim((string) ($data['building'] ?? 'Main Building')) ?: 'Main Building',
            ($f = trim((string) ($data['floor'] ?? ''))) !== '' ? $f : null,
            max(1, (int) ($data['capacity'] ?? 40)),
            $roomType,
            ($fac = trim((string) ($data['facilities'] ?? ''))) !== '' ? $fac : null,
            $status,
            $id,
        ]);
    }

    public function deleteClassroom(int $id): bool {
        $stmt = $this->db->prepare("DELETE FROM classrooms WHERE id = ?");
        return $stmt->execute([$id]);
    }

    // ── Departmental Routine CRUD & Conflict Check ────────────────────────────

    /**
     * Check if a classroom already has a scheduled class overlapping [start_time, end_time) on day_of_week.
     *
     * @return array|null The conflicting routine row, or null if free.
     */
    public function findConflict(int $classroomId, string $dayOfWeek, string $startTime, string $endTime, ?int $excludeId = null): ?array {
        $sql = "SELECT cr.*, c.room_number
                FROM class_routines cr
                JOIN classrooms c ON c.id = cr.classroom_id
                WHERE cr.classroom_id = ?
                  AND cr.day_of_week = ?
                  AND cr.start_time < ?
                  AND cr.end_time > ?";
        $params = [$classroomId, $dayOfWeek, $endTime, $startTime];

        if ($excludeId !== null) {
            $sql .= " AND cr.id != ?";
            $params[] = $excludeId;
        }
        $sql .= " LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function createRoutine(array $data): int {
        $classroomId = (int) ($data['classroom_id'] ?? 0);
        $dayOfWeek   = (string) ($data['day_of_week'] ?? '');
        $startTime   = $this->normalizeTime((string) ($data['start_time'] ?? ''));
        $endTime     = $this->normalizeTime((string) ($data['end_time'] ?? ''));
        $department  = trim((string) ($data['department'] ?? ''));
        $batch       = trim((string) ($data['batch'] ?? ''));
        $courseCode  = trim((string) ($data['course_code'] ?? ''));
        $courseTitle = trim((string) ($data['course_title'] ?? ''));
        $instructor  = trim((string) ($data['instructor_name'] ?? ''));

        if ($classroomId < 1 || !$this->getClassroomById($classroomId)) {
            throw new InvalidArgumentException('Please select a valid classroom.');
        }
        if (!in_array($dayOfWeek, self::DAYS, true)) {
            throw new InvalidArgumentException('Please select a valid day of the week.');
        }
        if ($startTime === '' || $endTime === '' || $startTime >= $endTime) {
            throw new InvalidArgumentException('End time must be later than start time.');
        }
        if ($department === '' || $batch === '' || $courseCode === '' || $courseTitle === '' || $instructor === '') {
            throw new InvalidArgumentException('Department, batch, course code, course title, and instructor are required.');
        }

        $conflict = $this->findConflict($classroomId, $dayOfWeek, $startTime, $endTime);
        if ($conflict) {
            $s = substr($conflict['start_time'], 0, 5);
            $e = substr($conflict['end_time'], 0, 5);
            throw new RuntimeException(
                "Room conflict: {$conflict['room_number']} already has {$conflict['course_code']} ({$conflict['department']} - {$conflict['batch']}) from {$s} to {$e} on {$dayOfWeek}."
            );
        }

        $stmt = $this->db->prepare(
            "INSERT INTO class_routines
             (classroom_id, day_of_week, start_time, end_time, department, batch, course_code, course_title, instructor_name)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $classroomId,
            $dayOfWeek,
            $startTime,
            $endTime,
            $department,
            $batch,
            $courseCode,
            $courseTitle,
            $instructor,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function deleteRoutine(int $id): bool {
        $stmt = $this->db->prepare("DELETE FROM class_routines WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public function getRoutines(array $filters = []): array {
        $sql = "SELECT cr.*, c.room_number, c.building, c.floor, c.room_type
                FROM class_routines cr
                JOIN classrooms c ON c.id = cr.classroom_id
                WHERE 1=1";
        $params = [];

        if (!empty($filters['classroom_id'])) {
            $sql .= " AND cr.classroom_id = ?";
            $params[] = (int) $filters['classroom_id'];
        }
        if (!empty($filters['day_of_week']) && in_array($filters['day_of_week'], self::DAYS, true)) {
            $sql .= " AND cr.day_of_week = ?";
            $params[] = $filters['day_of_week'];
        }
        if (!empty($filters['department'])) {
            $sql .= " AND cr.department = ?";
            $params[] = trim((string) $filters['department']);
        }
        if (!empty($filters['batch'])) {
            $sql .= " AND cr.batch = ?";
            $params[] = trim((string) $filters['batch']);
        }
        if (!empty($filters['search'])) {
            $like = '%' . trim((string) $filters['search']) . '%';
            $sql .= " AND (c.room_number LIKE ? OR cr.course_code LIKE ? OR cr.course_title LIKE ? OR cr.instructor_name LIKE ? OR cr.department LIKE ? OR cr.batch LIKE ?)";
            array_push($params, $like, $like, $like, $like, $like, $like);
        }

        $sql .= " ORDER BY cr.day_of_week ASC, cr.start_time ASC, c.room_number ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getDistinctDepartments(): array {
        return $this->db->query("SELECT DISTINCT department FROM class_routines ORDER BY department ASC")
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getDistinctBatches(): array {
        return $this->db->query("SELECT DISTINCT batch FROM class_routines ORDER BY batch ASC")
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    // ── Student Live Room Availability & Schedule Checkout ────────────────────

    /**
     * Get live status (free vs occupied + current/next class + full day schedule)
     * for all active classrooms at a given day and time.
     */
    public function getClassroomLiveStatus(string $dayOfWeek, string $timeStr, array $filters = []): array {
        $day  = in_array($dayOfWeek, self::DAYS, true) ? $dayOfWeek : date('l');
        $time = $this->normalizeTime($timeStr);
        if ($time === '') {
            $time = date('H:i:00');
        }

        $sql = "SELECT * FROM classrooms WHERE status = 'active'";
        $params = [];

        if (!empty($filters['room_type']) && in_array($filters['room_type'], ['lecture', 'lab', 'seminar'], true)) {
            $sql .= " AND room_type = ?";
            $params[] = $filters['room_type'];
        }
        if (!empty($filters['search'])) {
            $like = '%' . trim((string) $filters['search']) . '%';
            $sql .= " AND (room_number LIKE ? OR building LIKE ? OR facilities LIKE ?)";
            array_push($params, $like, $like, $like);
        }
        $sql .= " ORDER BY room_number ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch all routines for this day in one query
        $rStmt = $this->db->prepare(
            "SELECT * FROM class_routines WHERE day_of_week = ? ORDER BY start_time ASC"
        );
        $rStmt->execute([$day]);
        $dayRoutines = $rStmt->fetchAll(PDO::FETCH_ASSOC);

        $byRoom = [];
        foreach ($dayRoutines as $rt) {
            $byRoom[(int) $rt['classroom_id']][] = $rt;
        }

        $result = [];
        foreach ($rooms as $room) {
            $rid      = (int) $room['id'];
            $schedule = $byRoom[$rid] ?? [];
            $current  = null;
            $next     = null;

            foreach ($schedule as $slot) {
                if ($slot['start_time'] <= $time && $slot['end_time'] > $time) {
                    $current = $slot;
                } elseif ($slot['start_time'] > $time && $next === null) {
                    $next = $slot;
                }
            }

            $isFree = ($current === null);

            // Optional filter: free_only / occupied_only
            if (($filters['availability'] ?? '') === 'free' && !$isFree) {
                continue;
            }
            if (($filters['availability'] ?? '') === 'occupied' && $isFree) {
                continue;
            }

            // Optional filter: department or batch (matches current class or any class in room today)
            if (!empty($filters['department'])) {
                $dept = trim((string) $filters['department']);
                $hasDept = array_filter($schedule, fn($s) => strcasecmp($s['department'], $dept) === 0);
                if (empty($hasDept)) {
                    continue;
                }
            }
            if (!empty($filters['batch'])) {
                $batch = trim((string) $filters['batch']);
                $hasBatch = array_filter($schedule, fn($s) => strcasecmp($s['batch'], $batch) === 0);
                if (empty($hasBatch)) {
                    continue;
                }
            }

            $room['is_free']       = $isFree;
            $room['current_class'] = $current;
            $room['next_class']    = $next;
            $room['day_schedule']  = $schedule;
            $result[] = $room;
        }

        return $result;
    }

    // ── AI PDF Routine Merge & Import History ─────────────────────────────────

    /**
     * Merge extracted routine entries into the database:
     * auto-creates missing classrooms, merges/updates exact slot matches,
     * inserts new non-conflicting slots, and records the import in routine_imports.
     *
     * @param array<int, array<string, mixed>> $entries
     * @param array<string, mixed> $importMeta
     * @return array{classrooms_created: int, routines_merged: int, routines_skipped: int}
     */
    public function mergeImportedRoutines(array $entries, array $importMeta = []): array {
        $classroomsCreated = 0;
        $routinesMerged    = 0;
        $routinesSkipped   = 0;

        $findRoom = $this->db->prepare("SELECT id FROM classrooms WHERE LOWER(room_number) = LOWER(?) LIMIT 1");
        $findExact = $this->db->prepare(
            "SELECT id FROM class_routines
             WHERE classroom_id = ? AND day_of_week = ? AND start_time = ? AND end_time = ?
             LIMIT 1"
        );
        $updateExact = $this->db->prepare(
            "UPDATE class_routines
             SET department = ?, batch = ?, course_code = ?, course_title = ?, instructor_name = ?
             WHERE id = ?"
        );

        foreach ($entries as $entry) {
            $roomNumber = trim((string) ($entry['room_number'] ?? ''));
            $day        = (string) ($entry['day_of_week'] ?? '');
            $startTime  = $this->normalizeTime((string) ($entry['start_time'] ?? ''));
            $endTime    = $this->normalizeTime((string) ($entry['end_time'] ?? ''));

            if ($roomNumber === '' || !in_array($day, self::DAYS, true) || $startTime === '' || $endTime === '' || $startTime >= $endTime) {
                $routinesSkipped++;
                continue;
            }

            // 1. Find or auto-create classroom according to the routine
            $findRoom->execute([$roomNumber]);
            $existingRoom = $findRoom->fetch(PDO::FETCH_ASSOC);
            if ($existingRoom) {
                $classroomId = (int) $existingRoom['id'];
            } else {
                $classroomId = $this->createClassroom([
                    'room_number' => $roomNumber,
                    'building'    => $entry['building'] ?? 'Academic Building',
                    'room_type'   => $entry['room_type'] ?? 'lecture',
                    'capacity'    => (int) ($entry['capacity'] ?? 45),
                    'facilities'  => ($entry['room_type'] ?? '') === 'lab' ? 'Lab Workstations, Projector, AC' : 'Projector, Whiteboard, AC',
                    'status'      => 'active',
                ]);
                $classroomsCreated++;
            }

            $department = trim((string) ($entry['department'] ?? 'General')) ?: 'General';
            $batch      = trim((string) ($entry['batch'] ?? 'All Batches')) ?: 'All Batches';
            $courseCode = trim((string) ($entry['course_code'] ?? 'COURSE')) ?: 'COURSE';
            $courseTitle = trim((string) ($entry['course_title'] ?? $courseCode)) ?: $courseCode;
            $instructor = trim((string) ($entry['instructor_name'] ?? 'TBA')) ?: 'TBA';

            // 2. If exact slot exists for this room/day/time, merge (update) it cleanly
            $findExact->execute([$classroomId, $day, $startTime, $endTime]);
            $exactRow = $findExact->fetch(PDO::FETCH_ASSOC);
            if ($exactRow) {
                $updateExact->execute([$department, $batch, $courseCode, $courseTitle, $instructor, (int) $exactRow['id']]);
                $routinesMerged++;
                continue;
            }

            // 3. Otherwise check for partial overlap; insert if clear, skip if conflicting
            if ($this->findConflict($classroomId, $day, $startTime, $endTime)) {
                $routinesSkipped++;
                continue;
            }

            $this->createRoutine([
                'classroom_id'    => $classroomId,
                'day_of_week'     => $day,
                'start_time'      => $startTime,
                'end_time'        => $endTime,
                'department'      => $department,
                'batch'           => $batch,
                'course_code'     => $courseCode,
                'course_title'    => $courseTitle,
                'instructor_name' => $instructor,
            ]);
            $routinesMerged++;
        }

        // 4. Persist import log in database
        if (!empty($importMeta['original_filename'])) {
            $ins = $this->db->prepare(
                "INSERT INTO routine_imports
                 (original_filename, stored_filename, department_hint, batch_hint, ai_mode, classrooms_created, routines_merged, routines_skipped, uploaded_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $ins->execute([
                (string) $importMeta['original_filename'],
                (string) ($importMeta['stored_filename'] ?? ''),
                ($d = trim((string) ($importMeta['department_hint'] ?? ''))) !== '' ? $d : null,
                ($b = trim((string) ($importMeta['batch_hint'] ?? ''))) !== '' ? $b : null,
                (string) ($importMeta['ai_mode'] ?? 'built-in'),
                $classroomsCreated,
                $routinesMerged,
                $routinesSkipped,
                !empty($importMeta['uploaded_by']) ? (int) $importMeta['uploaded_by'] : null,
            ]);
        }

        return [
            'classrooms_created' => $classroomsCreated,
            'routines_merged'    => $routinesMerged,
            'routines_skipped'   => $routinesSkipped,
        ];
    }

    /**
     * Return recent PDF routine imports saved in the database.
     */
    public function getRecentImports(int $limit = 10): array {
        $limit = max(1, min(50, $limit));
        $stmt = $this->db->query(
            "SELECT ri.*, u.name AS uploader_name
             FROM routine_imports ri
             LEFT JOIN users u ON u.id = ri.uploaded_by
             ORDER BY ri.id DESC
             LIMIT {$limit}"
        );
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    private function normalizeTime(string $timeStr): string {
        $t = trim($timeStr);
        if (preg_match('/^\d{2}:\d{2}$/', $t)) {
            return $t . ':00';
        }
        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $t)) {
            return $t;
        }
        return '';
    }
}

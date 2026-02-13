<?php

declare(strict_types=1);

$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../utils/response.php';
require_once __DIR__ . '/../utils/jwt.php';
require_once __DIR__ . '/../middleware/auth.php';

function handleCors(array $config): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $allowedOrigins = $config['cors']['allowed_origins'];

    if (in_array($origin, $allowedOrigins, true)) {
        header("Access-Control-Allow-Origin: $origin");
    }

    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Access-Control-Allow-Credentials: true');

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        exit;
    }
}

handleCors($config);
$pdo = getPDO($config['db']);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = preg_replace('#^/index\.php#', '', $path);
$path = rtrim($path, '/') ?: '/';

function validateRequired(array $data, array $required): void
{
    foreach ($required as $field) {
        if (!isset($data[$field]) || trim((string) $data[$field]) === '') {
            jsonResponse(422, ['message' => "Field '$field' is required."]);
        }
    }
}

function paginateParams(): array
{
    $page = max((int)($_GET['page'] ?? 1), 1);
    $limit = min(max((int)($_GET['limit'] ?? 10), 1), 100);
    return [$page, $limit, ($page - 1) * $limit];
}

try {
    if ($path === '/api/auth/register' && $method === 'POST') {
        $data = parseJsonBody();
        validateRequired($data, ['name', 'email', 'password', 'role']);

        $allowedRoles = ['admin', 'doctor', 'patient'];
        if (!in_array($data['role'], $allowedRoles, true)) {
            jsonResponse(422, ['message' => 'Role must be admin, doctor, or patient.']);
        }

        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email');
        $stmt->execute(['email' => $data['email']]);
        if ($stmt->fetch()) {
            jsonResponse(409, ['message' => 'Email is already registered.']);
        }

        $pdo->beginTransaction();
        $userStmt = $pdo->prepare('INSERT INTO users (name, email, password, role) VALUES (:name, :email, :password, :role)');
        $userStmt->execute([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => password_hash($data['password'], PASSWORD_BCRYPT),
            'role' => $data['role'],
        ]);
        $userId = (int) $pdo->lastInsertId();

        if ($data['role'] === 'patient') {
            validateRequired($data, ['age', 'gender', 'phone', 'address']);
            $stmt = $pdo->prepare('INSERT INTO patients (user_id, age, gender, phone, address) VALUES (:user_id, :age, :gender, :phone, :address)');
            $stmt->execute([
                'user_id' => $userId,
                'age' => (int) $data['age'],
                'gender' => $data['gender'],
                'phone' => $data['phone'],
                'address' => $data['address'],
            ]);
        }

        if ($data['role'] === 'doctor') {
            validateRequired($data, ['specialization', 'department']);
            $stmt = $pdo->prepare('INSERT INTO doctors (user_id, specialization, department) VALUES (:user_id, :specialization, :department)');
            $stmt->execute([
                'user_id' => $userId,
                'specialization' => $data['specialization'],
                'department' => $data['department'],
            ]);
        }

        $pdo->commit();
        jsonResponse(201, ['message' => 'User registered successfully.', 'user_id' => $userId]);
    }

    if ($path === '/api/auth/login' && $method === 'POST') {
        $data = parseJsonBody();
        validateRequired($data, ['email', 'password']);

        $stmt = $pdo->prepare('SELECT id, name, email, password, role FROM users WHERE email = :email');
        $stmt->execute(['email' => strtolower($data['email'])]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($data['password'], $user['password'])) {
            jsonResponse(401, ['message' => 'Invalid credentials.']);
        }

        $payload = [
            'sub' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role'],
            'iss' => $config['jwt']['issuer'],
            'iat' => time(),
            'exp' => time() + (int) $config['jwt']['expiry_seconds'],
        ];

        $token = createJwt($payload, $config['jwt']['secret']);
        unset($user['password']);

        jsonResponse(200, ['token' => $token, 'user' => $user]);
    }

    if ($path === '/api/patients' && $method === 'GET') {
        requireAuth($config, ['admin', 'doctor']);
        [$page, $limit, $offset] = paginateParams();
        $search = trim($_GET['search'] ?? '');

        $query = 'SELECT p.id, p.user_id, u.name, u.email, p.age, p.gender, p.phone, p.address
                  FROM patients p JOIN users u ON p.user_id = u.id';
        $params = [];

        if ($search !== '') {
            $query .= ' WHERE u.name LIKE :search OR u.email LIKE :search OR p.phone LIKE :search';
            $params['search'] = "%$search%";
        }

        $query .= ' ORDER BY p.id DESC LIMIT :limit OFFSET :offset';
        $stmt = $pdo->prepare($query);
        foreach ($params as $k => $v) {
            $stmt->bindValue(":$k", $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        jsonResponse(200, ['page' => $page, 'limit' => $limit, 'data' => $stmt->fetchAll()]);
    }

    if ($path === '/api/patients' && $method === 'POST') {
        requireAuth($config, ['admin']);
        $data = parseJsonBody();
        validateRequired($data, ['name', 'email', 'password', 'age', 'gender', 'phone', 'address']);

        $pdo->beginTransaction();
        $stmt = $pdo->prepare('INSERT INTO users (name, email, password, role) VALUES (:name, :email, :password, :role)');
        $stmt->execute([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => password_hash($data['password'], PASSWORD_BCRYPT),
            'role' => 'patient',
        ]);

        $userId = (int) $pdo->lastInsertId();
        $stmt = $pdo->prepare('INSERT INTO patients (user_id, age, gender, phone, address) VALUES (:user_id, :age, :gender, :phone, :address)');
        $stmt->execute([
            'user_id' => $userId,
            'age' => (int) $data['age'],
            'gender' => $data['gender'],
            'phone' => $data['phone'],
            'address' => $data['address'],
        ]);
        $pdo->commit();
        jsonResponse(201, ['message' => 'Patient created successfully.', 'user_id' => $userId]);
    }

    if (preg_match('#^/api/patients/(\d+)$#', $path, $matches)) {
        $patientId = (int) $matches[1];
        if ($method === 'PUT') {
            requireAuth($config, ['admin']);
            $data = parseJsonBody();
            validateRequired($data, ['age', 'gender', 'phone', 'address']);
            $stmt = $pdo->prepare('UPDATE patients SET age=:age, gender=:gender, phone=:phone, address=:address WHERE id=:id');
            $stmt->execute([
                'id' => $patientId,
                'age' => (int) $data['age'],
                'gender' => $data['gender'],
                'phone' => $data['phone'],
                'address' => $data['address'],
            ]);
            jsonResponse(200, ['message' => 'Patient updated.']);
        }

        if ($method === 'DELETE') {
            requireAuth($config, ['admin']);
            $stmt = $pdo->prepare('DELETE FROM patients WHERE id = :id');
            $stmt->execute(['id' => $patientId]);
            jsonResponse(200, ['message' => 'Patient deleted.']);
        }
    }

    if ($path === '/api/doctors' && $method === 'GET') {
        requireAuth($config, ['admin', 'patient']);
        [$page, $limit, $offset] = paginateParams();
        $search = trim($_GET['search'] ?? '');

        $query = 'SELECT d.id, d.user_id, u.name, u.email, d.specialization, d.department
                  FROM doctors d JOIN users u ON d.user_id = u.id';
        $params = [];
        if ($search !== '') {
            $query .= ' WHERE u.name LIKE :search OR d.specialization LIKE :search OR d.department LIKE :search';
            $params['search'] = "%$search%";
        }

        $query .= ' ORDER BY d.id DESC LIMIT :limit OFFSET :offset';
        $stmt = $pdo->prepare($query);
        foreach ($params as $k => $v) {
            $stmt->bindValue(":$k", $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        jsonResponse(200, ['page' => $page, 'limit' => $limit, 'data' => $stmt->fetchAll()]);
    }

    if ($path === '/api/doctors' && $method === 'POST') {
        requireAuth($config, ['admin']);
        $data = parseJsonBody();
        validateRequired($data, ['name', 'email', 'password', 'specialization', 'department']);

        $pdo->beginTransaction();
        $stmt = $pdo->prepare('INSERT INTO users (name, email, password, role) VALUES (:name, :email, :password, :role)');
        $stmt->execute([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => password_hash($data['password'], PASSWORD_BCRYPT),
            'role' => 'doctor',
        ]);
        $userId = (int) $pdo->lastInsertId();
        $stmt = $pdo->prepare('INSERT INTO doctors (user_id, specialization, department) VALUES (:user_id, :specialization, :department)');
        $stmt->execute([
            'user_id' => $userId,
            'specialization' => $data['specialization'],
            'department' => $data['department'],
        ]);
        $pdo->commit();

        jsonResponse(201, ['message' => 'Doctor created.', 'user_id' => $userId]);
    }

    if (preg_match('#^/api/doctors/(\d+)$#', $path, $matches)) {
        $doctorId = (int) $matches[1];
        if ($method === 'PUT') {
            requireAuth($config, ['admin']);
            $data = parseJsonBody();
            validateRequired($data, ['specialization', 'department']);
            $stmt = $pdo->prepare('UPDATE doctors SET specialization=:specialization, department=:department WHERE id=:id');
            $stmt->execute([
                'id' => $doctorId,
                'specialization' => $data['specialization'],
                'department' => $data['department'],
            ]);
            jsonResponse(200, ['message' => 'Doctor updated.']);
        }

        if ($method === 'DELETE') {
            requireAuth($config, ['admin']);
            $stmt = $pdo->prepare('DELETE FROM doctors WHERE id=:id');
            $stmt->execute(['id' => $doctorId]);
            jsonResponse(200, ['message' => 'Doctor deleted.']);
        }
    }

    if ($path === '/api/appointments' && $method === 'GET') {
        $auth = requireAuth($config, ['admin', 'doctor', 'patient']);
        [$page, $limit, $offset] = paginateParams();
        $search = trim($_GET['search'] ?? '');

        $query = 'SELECT a.id, a.patient_id, a.doctor_id, a.date, a.status,
                         pu.name AS patient_name, du.name AS doctor_name
                  FROM appointments a
                  JOIN patients p ON a.patient_id = p.id
                  JOIN users pu ON p.user_id = pu.id
                  JOIN doctors d ON a.doctor_id = d.id
                  JOIN users du ON d.user_id = du.id';

        $conditions = [];
        $params = [];

        if ($auth['role'] === 'patient') {
            $conditions[] = 'p.user_id = :uid';
            $params['uid'] = (int) $auth['sub'];
        }

        if ($auth['role'] === 'doctor') {
            $conditions[] = 'd.user_id = :uid';
            $params['uid'] = (int) $auth['sub'];
        }

        if ($search !== '') {
            $conditions[] = '(pu.name LIKE :search OR du.name LIKE :search OR a.status LIKE :search)';
            $params['search'] = "%$search%";
        }

        if ($conditions) {
            $query .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $query .= ' ORDER BY a.date DESC LIMIT :limit OFFSET :offset';
        $stmt = $pdo->prepare($query);
        foreach ($params as $k => $v) {
            $stmt->bindValue(":$k", $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        jsonResponse(200, ['page' => $page, 'limit' => $limit, 'data' => $stmt->fetchAll()]);
    }

    if ($path === '/api/appointments' && $method === 'POST') {
        $auth = requireAuth($config, ['admin', 'patient']);
        $data = parseJsonBody();
        validateRequired($data, ['patient_id', 'doctor_id', 'date', 'status']);

        if ($auth['role'] === 'patient') {
            $patientCheck = $pdo->prepare('SELECT id FROM patients WHERE id = :pid AND user_id = :uid');
            $patientCheck->execute(['pid' => (int) $data['patient_id'], 'uid' => (int) $auth['sub']]);
            if (!$patientCheck->fetch()) {
                jsonResponse(403, ['message' => 'Patients can only book for their own profile.']);
            }
        }

        $stmt = $pdo->prepare('INSERT INTO appointments (patient_id, doctor_id, date, status) VALUES (:patient_id, :doctor_id, :date, :status)');
        $stmt->execute([
            'patient_id' => (int) $data['patient_id'],
            'doctor_id' => (int) $data['doctor_id'],
            'date' => $data['date'],
            'status' => $data['status'],
        ]);

        jsonResponse(201, ['message' => 'Appointment created.', 'id' => (int) $pdo->lastInsertId()]);
    }

    if (preg_match('#^/api/appointments/(\d+)$#', $path, $matches)) {
        $appointmentId = (int) $matches[1];
        if ($method === 'PUT') {
            requireAuth($config, ['admin', 'doctor']);
            $data = parseJsonBody();
            validateRequired($data, ['date', 'status']);
            $stmt = $pdo->prepare('UPDATE appointments SET date=:date, status=:status WHERE id=:id');
            $stmt->execute(['id' => $appointmentId, 'date' => $data['date'], 'status' => $data['status']]);
            jsonResponse(200, ['message' => 'Appointment updated.']);
        }

        if ($method === 'DELETE') {
            requireAuth($config, ['admin']);
            $stmt = $pdo->prepare('DELETE FROM appointments WHERE id=:id');
            $stmt->execute(['id' => $appointmentId]);
            jsonResponse(200, ['message' => 'Appointment deleted.']);
        }
    }

    if (preg_match('#^/api/appointments/(\d+)/status$#', $path, $matches) && $method === 'PUT') {
        requireAuth($config, ['admin', 'doctor']);
        $appointmentId = (int) $matches[1];
        $data = parseJsonBody();
        validateRequired($data, ['status']);

        $stmt = $pdo->prepare('UPDATE appointments SET status=:status WHERE id=:id');
        $stmt->execute(['id' => $appointmentId, 'status' => $data['status']]);
        jsonResponse(200, ['message' => 'Appointment status updated.']);
    }

    if ($path === '/api/prescriptions' && $method === 'GET') {
        requireAuth($config, ['admin', 'doctor', 'patient']);
        [$page, $limit, $offset] = paginateParams();
        $stmt = $pdo->prepare('SELECT id, appointment_id, diagnosis, medicines FROM prescriptions ORDER BY id DESC LIMIT :limit OFFSET :offset');
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        jsonResponse(200, ['page' => $page, 'limit' => $limit, 'data' => $stmt->fetchAll()]);
    }

    if ($path === '/api/prescriptions' && $method === 'POST') {
        requireAuth($config, ['doctor', 'admin']);
        $data = parseJsonBody();
        validateRequired($data, ['appointment_id', 'diagnosis', 'medicines']);

        $stmt = $pdo->prepare('INSERT INTO prescriptions (appointment_id, diagnosis, medicines) VALUES (:appointment_id, :diagnosis, :medicines)');
        $stmt->execute([
            'appointment_id' => (int) $data['appointment_id'],
            'diagnosis' => $data['diagnosis'],
            'medicines' => $data['medicines'],
        ]);

        jsonResponse(201, ['message' => 'Prescription created.', 'id' => (int) $pdo->lastInsertId()]);
    }

    if (preg_match('#^/api/prescriptions/(\d+)$#', $path, $matches)) {
        $id = (int) $matches[1];
        if ($method === 'PUT') {
            requireAuth($config, ['doctor', 'admin']);
            $data = parseJsonBody();
            validateRequired($data, ['diagnosis', 'medicines']);
            $stmt = $pdo->prepare('UPDATE prescriptions SET diagnosis=:diagnosis, medicines=:medicines WHERE id=:id');
            $stmt->execute(['id' => $id, 'diagnosis' => $data['diagnosis'], 'medicines' => $data['medicines']]);
            jsonResponse(200, ['message' => 'Prescription updated.']);
        }

        if ($method === 'DELETE') {
            requireAuth($config, ['admin']);
            $stmt = $pdo->prepare('DELETE FROM prescriptions WHERE id=:id');
            $stmt->execute(['id' => $id]);
            jsonResponse(200, ['message' => 'Prescription deleted.']);
        }
    }

    if ($path === '/api/bills' && $method === 'GET') {
        $auth = requireAuth($config, ['admin', 'patient']);
        [$page, $limit, $offset] = paginateParams();

        $query = 'SELECT b.id, b.patient_id, b.amount, b.status, b.created_at, u.name AS patient_name
                  FROM bills b
                  JOIN patients p ON b.patient_id = p.id
                  JOIN users u ON p.user_id = u.id';
        $params = [];
        if ($auth['role'] === 'patient') {
            $query .= ' WHERE p.user_id = :uid';
            $params['uid'] = (int) $auth['sub'];
        }
        $query .= ' ORDER BY b.created_at DESC LIMIT :limit OFFSET :offset';

        $stmt = $pdo->prepare($query);
        foreach ($params as $k => $v) {
            $stmt->bindValue(":$k", $v, PDO::PARAM_INT);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        jsonResponse(200, ['page' => $page, 'limit' => $limit, 'data' => $stmt->fetchAll()]);
    }

    if ($path === '/api/bills' && $method === 'POST') {
        requireAuth($config, ['admin']);
        $data = parseJsonBody();
        validateRequired($data, ['patient_id', 'amount', 'status']);
        $stmt = $pdo->prepare('INSERT INTO bills (patient_id, amount, status) VALUES (:patient_id, :amount, :status)');
        $stmt->execute([
            'patient_id' => (int) $data['patient_id'],
            'amount' => (float) $data['amount'],
            'status' => $data['status'],
        ]);
        jsonResponse(201, ['message' => 'Bill generated.', 'id' => (int) $pdo->lastInsertId()]);
    }

    if (preg_match('#^/api/bills/(\d+)$#', $path, $matches)) {
        $id = (int) $matches[1];
        if ($method === 'PUT') {
            requireAuth($config, ['admin']);
            $data = parseJsonBody();
            validateRequired($data, ['amount', 'status']);
            $stmt = $pdo->prepare('UPDATE bills SET amount=:amount, status=:status WHERE id=:id');
            $stmt->execute(['id' => $id, 'amount' => (float) $data['amount'], 'status' => $data['status']]);
            jsonResponse(200, ['message' => 'Bill updated.']);
        }

        if ($method === 'DELETE') {
            requireAuth($config, ['admin']);
            $stmt = $pdo->prepare('DELETE FROM bills WHERE id=:id');
            $stmt->execute(['id' => $id]);
            jsonResponse(200, ['message' => 'Bill deleted.']);
        }
    }

    if (preg_match('#^/api/bills/(\d+)/invoice$#', $path, $matches) && $method === 'GET') {
        requireAuth($config, ['admin', 'patient']);
        $id = (int) $matches[1];
        $stmt = $pdo->prepare('SELECT b.id, b.amount, b.status, b.created_at, u.name AS patient_name, u.email
                               FROM bills b
                               JOIN patients p ON b.patient_id = p.id
                               JOIN users u ON p.user_id = u.id
                               WHERE b.id = :id');
        $stmt->execute(['id' => $id]);
        $bill = $stmt->fetch();

        if (!$bill) {
            jsonResponse(404, ['message' => 'Bill not found.']);
        }

        jsonResponse(200, ['invoice' => $bill]);
    }

    jsonResponse(404, ['message' => 'Route not found.']);
} catch (Throwable $th) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    jsonResponse(500, ['message' => 'Server error.', 'error' => $th->getMessage()]);
}

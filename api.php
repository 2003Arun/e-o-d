<?php
session_start();
include("config/db.php");
header("Content-Type: application/json; charset=utf-8");

$action = $_GET['action'] ?? '';

function ensureUsersEmailColumn($conn) {
    $check = $conn->query("SHOW COLUMNS FROM users LIKE 'email'");
    if ($check && $check->num_rows === 0) {
        $conn->query("ALTER TABLE users ADD COLUMN email VARCHAR(255) NULL");
    }
}

function ensureUsersLastSeenColumn($conn) {
    $check = $conn->query("SHOW COLUMNS FROM users LIKE 'last_seen'");
    if ($check && $check->num_rows === 0) {
        $conn->query("ALTER TABLE users ADD COLUMN last_seen DATETIME NULL");
    }
}

function touchUserLastSeen($conn, $userId) {
    ensureUsersLastSeenColumn($conn);
    $userId = (int)$userId;
    if ($userId > 0) {
        $conn->query("UPDATE users SET last_seen = NOW() WHERE id = $userId");
    }
}

function ensureMessagesSchema($conn) {
    $conn->query("
        CREATE TABLE IF NOT EXISTS messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sender_id INT NOT NULL,
            receiver_id INT NOT NULL,
            message TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL,
            deleted_at DATETIME NULL
        )
    ");

    $hasId = $conn->query("SHOW COLUMNS FROM messages LIKE 'id'");
    if ($hasId && $hasId->num_rows === 0) {
        $conn->query("ALTER TABLE messages ADD COLUMN id INT AUTO_INCREMENT PRIMARY KEY FIRST");
    }

    $hasCreatedAt = $conn->query("SHOW COLUMNS FROM messages LIKE 'created_at'");
    if ($hasCreatedAt && $hasCreatedAt->num_rows === 0) {
        $conn->query("ALTER TABLE messages ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
    }

    $hasUpdatedAt = $conn->query("SHOW COLUMNS FROM messages LIKE 'updated_at'");
    if ($hasUpdatedAt && $hasUpdatedAt->num_rows === 0) {
        $conn->query("ALTER TABLE messages ADD COLUMN updated_at DATETIME NULL");
    }

    $hasDeletedAt = $conn->query("SHOW COLUMNS FROM messages LIKE 'deleted_at'");
    if ($hasDeletedAt && $hasDeletedAt->num_rows === 0) {
        $conn->query("ALTER TABLE messages ADD COLUMN deleted_at DATETIME NULL");
    }
}

function ensureReadableViews($conn) {
    ensureMessagesSchema($conn);

    $conn->query("
        CREATE OR REPLACE VIEW view_posts_with_usernames AS
        SELECT
            p.id,
            p.user_id,
            u.username AS username,
            p.image,
            p.caption
        FROM posts p
        JOIN users u ON u.id = p.user_id
    ");

    $conn->query("
        CREATE OR REPLACE VIEW view_likes_with_usernames AS
        SELECT
            l.id,
            l.post_id,
            l.user_id,
            u.username AS username
        FROM likes l
        JOIN users u ON u.id = l.user_id
    ");

    $conn->query("
        CREATE OR REPLACE VIEW view_comments_with_usernames AS
        SELECT
            c.id,
            c.post_id,
            c.user_id,
            u.username AS username,
            c.comment
        FROM comments c
        JOIN users u ON u.id = c.user_id
    ");

    $conn->query("
        CREATE OR REPLACE VIEW view_messages_with_usernames AS
        SELECT
            m.id,
            m.sender_id,
            su.username AS sender_username,
            m.receiver_id,
            ru.username AS receiver_username,
            m.message,
            m.created_at,
            m.updated_at,
            m.deleted_at
        FROM messages m
        JOIN users su ON su.id = m.sender_id
        JOIN users ru ON ru.id = m.receiver_id
    ");
}

function requireLogin($conn) {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(["status"=>"error","message"=>"Not logged in"]);
        exit;
    }
    touchUserLastSeen($conn, (int)$_SESSION['user_id']);
}

ensureReadableViews($conn);

function ensureLoginHistoryTable($conn) {
    $conn->query("
        CREATE TABLE IF NOT EXISTS login_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            username VARCHAR(255) NOT NULL,
            status VARCHAR(50) NOT NULL,
            ip_address VARCHAR(45) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )
    ");
}

function logLoginAttempt($conn, $userId, $username, $status) {
    ensureLoginHistoryTable($conn);
    $safeUsername = $conn->real_escape_string($username);
    $safeStatus = $conn->real_escape_string($status);
    $ip = $conn->real_escape_string($_SERVER['REMOTE_ADDR'] ?? '');
    $userIdSql = $userId === null ? "NULL" : (int)$userId;

    $conn->query("
        INSERT INTO login_history (user_id, username, status, ip_address)
        VALUES ($userIdSql, '$safeUsername', '$safeStatus', '$ip')
    ");
}

if ($action == "login") {
    $username = $conn->real_escape_string($_POST['username'] ?? '');
    $password = $conn->real_escape_string($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        logLoginAttempt($conn, null, $username, "invalid");
        echo json_encode(["status"=>"invalid"]);
        exit;
    }

    $result = $conn->query("SELECT * FROM users WHERE username='$username'");

    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        if ($user['password'] == $password) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            touchUserLastSeen($conn, (int)$user['id']);
            logLoginAttempt($conn, (int)$user['id'], $user['username'], "success");
            echo json_encode(["status"=>"success","username"=>$user['username']]);
        } else {
            logLoginAttempt($conn, (int)$user['id'], $user['username'], "wrong_password");
            echo json_encode(["status"=>"wrong"]);
        }
    } else {
        logLoginAttempt($conn, null, $username, "not_found");
        echo json_encode(["status"=>"not_found"]);
    }
}

if ($action == "register") {
    ensureUsersEmailColumn($conn);

    $username = $conn->real_escape_string($_POST['username'] ?? '');
    $email = $conn->real_escape_string($_POST['email'] ?? '');
    $password = $conn->real_escape_string($_POST['password'] ?? '');

    if ($username === '' || $email === '' || $password === '') {
        echo json_encode(["status"=>"invalid"]);
        exit;
    }

    $check = $conn->query("SELECT id FROM users WHERE username='$username'");
    if ($check && $check->num_rows > 0) {
        echo json_encode(["status"=>"exists"]);
        exit;
    }

    $ok = $conn->query("INSERT INTO users (username,email,password) VALUES ('$username','$email','$password')");
    if ($ok) {
        $_SESSION['user_id'] = $conn->insert_id;
        $_SESSION['username'] = $username;
        touchUserLastSeen($conn, (int)$conn->insert_id);
        echo json_encode(["status"=>"registered","username"=>$username]);
    } else {
        echo json_encode(["status"=>"error"]);
    }
}

if ($action == "add_post") {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(["status"=>"error","message"=>"Not logged in"]);
        exit;
    }

    $user_id = (int)$_SESSION['user_id'];
    $caption = $conn->real_escape_string($_POST['caption'] ?? '');
    $image = '';

    if (isset($_FILES['imageFile']) && $_FILES['imageFile']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . "/uploads";
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $tmpPath = $_FILES['imageFile']['tmp_name'];
        $mime = mime_content_type($tmpPath);
        if (strpos($mime, 'image/') !== 0) {
            echo json_encode(["status"=>"error","message"=>"Invalid image file"]);
            exit;
        }

        $ext = pathinfo($_FILES['imageFile']['name'], PATHINFO_EXTENSION);
        if (!$ext) {
            $ext = 'jpg';
        }

        $fileName = uniqid("post_", true) . "." . strtolower($ext);
        $targetPath = $uploadDir . "/" . $fileName;

        if (!move_uploaded_file($tmpPath, $targetPath)) {
            echo json_encode(["status"=>"error","message"=>"Could not save uploaded file"]);
            exit;
        }

        $image = "uploads/" . $fileName;
    } else if (!empty($_POST['image'])) {
        // Backward compatibility: old frontend sent base64 data URL in 'image'
        $image = $conn->real_escape_string($_POST['image']);
    } else {
        echo json_encode(["status"=>"error","message"=>"No image provided"]);
        exit;
    }

    $image = $conn->real_escape_string($image);
    $ok = $conn->query("INSERT INTO posts (user_id,image,caption)
    VALUES ('$user_id','$image','$caption')");

    if ($ok) {
        echo json_encode(["status"=>"success"]);
    } else {
        echo json_encode(["status"=>"error","message"=>"Database insert failed"]);
    }
}

if ($action == "get_posts") {

    $result = $conn->query("
    SELECT posts.*, users.username,
    (SELECT COUNT(*) FROM likes WHERE likes.post_id = posts.id) as like_count
    FROM posts
    JOIN users ON posts.user_id = users.id
    ORDER BY posts.id DESC
    ");

    $posts = [];

    while($row = $result->fetch_assoc()){
        $image = (string)($row['image'] ?? '');
        if ($image !== '' &&
            strpos($image, 'data:image') !== 0 &&
            strpos($image, 'http://') !== 0 &&
            strpos($image, 'https://') !== 0 &&
            strpos($image, '/') !== 0 &&
            strpos($image, 'uploads/') !== 0) {
            $row['image'] = 'uploads/' . $image;
        }

        $comments = [];
        $c = $conn->query("
            SELECT comments.comment, users.username
            FROM comments
            JOIN users ON comments.user_id = users.id
            WHERE comments.post_id = ".$row['id']
        );

        while($com = $c->fetch_assoc()){
            $comments[] = $com;
        }

        $row['comments'] = $comments;
        $posts[] = $row;
    }

    $json = json_encode($posts, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    echo $json !== false ? $json : "[]";
}

if ($action == "like_post") {
    $post_id = $_POST['post_id'];
    $user_id = $_SESSION['user_id'];

    $check = $conn->query("SELECT * FROM likes WHERE post_id='$post_id' AND user_id='$user_id'");
    if($check->num_rows == 0){
        $conn->query("INSERT INTO likes (post_id,user_id) VALUES ('$post_id','$user_id')");
    }
}

if ($action == "add_comment") {
    $post_id = $_POST['post_id'];
    $user_id = $_SESSION['user_id'];
    $comment = $_POST['comment'];

    $conn->query("INSERT INTO comments (post_id,user_id,comment)
    VALUES ('$post_id','$user_id','$comment')");
}

if ($action == "send_message") {
    requireLogin($conn);
    ensureMessagesSchema($conn);

    $sender = (int)$_SESSION['user_id'];
    $receiverUsername = $conn->real_escape_string(trim($_POST['receiver_username'] ?? ''));
    $receiver = (int)($_POST['receiver_id'] ?? 0);
    $message = $conn->real_escape_string(trim($_POST['message'] ?? ''));

    if ($message === '') {
        echo json_encode(["status"=>"error","message"=>"Message cannot be empty"]);
        exit;
    }

    if ($receiverUsername !== '') {
        $u = $conn->query("SELECT id FROM users WHERE username='$receiverUsername' LIMIT 1");
        if (!$u || $u->num_rows === 0) {
            echo json_encode(["status"=>"error","message"=>"Receiver username not found"]);
            exit;
        }
        $receiver = (int)$u->fetch_assoc()['id'];
    }

    if ($receiver <= 0 || $receiver === $sender) {
        echo json_encode(["status"=>"error","message"=>"Invalid receiver"]);
        exit;
    }

    $ok = $conn->query("INSERT INTO messages (sender_id,receiver_id,message)
    VALUES ('$sender','$receiver','$message')");

    if ($ok) {
        echo json_encode(["status"=>"success"]);
    } else {
        echo json_encode(["status"=>"error","message"=>"Could not send message"]);
    }
}

if ($action == "get_chat_users") {
    requireLogin($conn);
    ensureMessagesSchema($conn);
    ensureUsersLastSeenColumn($conn);

    $me = (int)$_SESSION['user_id'];
    $users = [];

    $sql = "
        SELECT
            u.id,
            u.username,
            u.last_seen,
            (
                SELECT m.message
                FROM messages m
                WHERE (
                    (m.sender_id = $me AND m.receiver_id = u.id)
                    OR (m.sender_id = u.id AND m.receiver_id = $me)
                ) AND m.deleted_at IS NULL
                ORDER BY m.created_at DESC, m.id DESC
                LIMIT 1
            ) AS last_message,
            (
                SELECT m.created_at
                FROM messages m
                WHERE (
                    (m.sender_id = $me AND m.receiver_id = u.id)
                    OR (m.sender_id = u.id AND m.receiver_id = $me)
                ) AND m.deleted_at IS NULL
                ORDER BY m.created_at DESC, m.id DESC
                LIMIT 1
            ) AS last_time
        FROM users u
        WHERE u.id <> $me
        ORDER BY
            CASE WHEN last_time IS NULL THEN 1 ELSE 0 END,
            last_time DESC,
            u.username ASC
    ";

    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $lastSeenTs = strtotime($row['last_seen'] ?? '');
            $isOnline = $lastSeenTs && $lastSeenTs >= (time() - 300);
            $users[] = [
                "id" => (int)$row['id'],
                "username" => $row['username'],
                "online" => $isOnline ? true : false,
                "last_message" => $row['last_message'] ?? ""
            ];
        }
    }

    echo json_encode($users, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}

if ($action == "get_messages") {
    requireLogin($conn);
    ensureMessagesSchema($conn);

    $me = (int)$_SESSION['user_id'];
    $withUser = $conn->real_escape_string(trim($_GET['with_user'] ?? ''));
    if ($withUser === '') {
        echo json_encode([]);
        exit;
    }

    $u = $conn->query("SELECT id FROM users WHERE username='$withUser' LIMIT 1");
    if (!$u || $u->num_rows === 0) {
        echo json_encode([]);
        exit;
    }
    $other = (int)$u->fetch_assoc()['id'];

    $messages = [];
    $result = $conn->query("
        SELECT
            m.id,
            m.sender_id,
            m.receiver_id,
            m.message,
            m.created_at,
            m.updated_at
        FROM messages m
        WHERE (
            (m.sender_id = $me AND m.receiver_id = $other)
            OR (m.sender_id = $other AND m.receiver_id = $me)
        ) AND m.deleted_at IS NULL
        ORDER BY m.created_at ASC, m.id ASC
    ");

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $row['id'] = (int)$row['id'];
            $row['is_mine'] = ((int)$row['sender_id'] === $me);
            $messages[] = $row;
        }
    }

    echo json_encode($messages, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}

if ($action == "edit_message") {
    requireLogin($conn);
    ensureMessagesSchema($conn);

    $me = (int)$_SESSION['user_id'];
    $messageId = (int)($_POST['message_id'] ?? 0);
    $message = $conn->real_escape_string(trim($_POST['message'] ?? ''));

    if ($messageId <= 0 || $message === '') {
        echo json_encode(["status"=>"error","message"=>"Invalid message"]);
        exit;
    }

    $ok = $conn->query("
        UPDATE messages
        SET message = '$message', updated_at = NOW()
        WHERE id = $messageId AND sender_id = $me
        LIMIT 1
    ");

    if ($ok && $conn->affected_rows > 0) {
        echo json_encode(["status"=>"success"]);
    } else {
        echo json_encode(["status"=>"error","message"=>"Edit not allowed"]);
    }
}

if ($action == "delete_message") {
    requireLogin($conn);
    ensureMessagesSchema($conn);

    $me = (int)$_SESSION['user_id'];
    $messageId = (int)($_POST['message_id'] ?? 0);
    if ($messageId <= 0) {
        echo json_encode(["status"=>"error","message"=>"Invalid message id"]);
        exit;
    }

    $ok = $conn->query("DELETE FROM messages WHERE id = $messageId AND sender_id = $me LIMIT 1");
    if ($ok && $conn->affected_rows > 0) {
        echo json_encode(["status"=>"success"]);
    } else {
        echo json_encode(["status"=>"error","message"=>"Delete not allowed"]);
    }
}
?>

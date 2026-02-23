<?php session_start(); ?>
<!DOCTYPE html>
<html>
<head>
    <title>SocialGram</title>
    <link rel="stylesheet" href="assets/style.css?v=<?php echo filemtime(__DIR__ . '/assets/style.css'); ?>">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
</head>
<body>

<div id="loginPage" class="center-page">
    <div class="login-card">
        <h1 class="logo">SocialGram</h1>
        <input type="text" id="loginUsername" placeholder="Username">
        <input type="password" id="loginPassword" placeholder="Password">
        <div class="auth-actions">
            <button onclick="handleLogin()">Login</button>
            <button onclick="showRegisterPage()">Register</button>
        </div>
    </div>
</div>

<div id="registerPage" class="center-page" style="display:none;">
    <div class="login-card">
        <h1 class="logo">Register</h1>
        <input type="text" id="registerUsername" placeholder="Username">
        <input type="email" id="registerEmail" placeholder="Email">
        <input type="password" id="registerPassword" placeholder="Password">
        <div class="auth-actions">
            <button onclick="handleRegister()">Create Account</button>
            <button onclick="showLoginPage()">Back To Login</button>
        </div>
    </div>
</div>

<div id="app" style="display:none;">
    <nav class="navbar">
        <h2 class="logo-small">SocialGram</h2>
        
        <div class="nav-right">
            <span id="loggedUser"></span>
            <i class="fa-solid fa-house" onclick="showHomePage()"></i>
            <i class="fa-solid fa-paper-plane" onclick="showMessages()"></i>
            <i class="fa-solid fa-right-from-bracket" onclick="logout()"></i>
        </div>
    </nav>

    <div id="homePage">
        <div class="upload-card">
            <input type="file" id="imageInput">
            <textarea id="caption" placeholder="Write caption..."></textarea>
            <button onclick="uploadPost()">Share</button>
        </div>
        <div id="postsContainer" class="feed"></div>
    </div>

    <div id="messagePage" style="display:none;">
        <div class="message-shell">
            <aside class="chat-users">
                <div class="chat-users-head">
                    <h3>Users</h3>
                    <button type="button" onclick="loadChatUsers()">
                        <i class="fa-solid fa-rotate-right"></i>
                    </button>
                </div>
                <div id="onlineUsers" class="chat-users-list"></div>
            </aside>

            <section class="chat-panel">
                <div class="chat-header">
                    <div>
                        <h3 id="chatWithLabel">Select a user</h3>
                        <small>Send by username</small>
                    </div>
                    <input type="text" id="receiverUsername" placeholder="Receiver username">
                </div>

                <div id="messageList" class="chat-messages"></div>

                <div class="message-input">
                    <input type="text" id="messageText" placeholder="Type message">
                    <button onclick="sendMessage()">Send</button>
                </div>
            </section>
        </div>
    </div>
</div>

<script src="assets/app.js?v=<?php echo filemtime(__DIR__ . '/assets/app.js'); ?>"></script>
</body>
</html>

function handleLogin(){
    let username = document.getElementById("loginUsername").value.trim();
    let password = document.getElementById("loginPassword").value;

    if(!username || !password){
        alert("Please enter username and password.");
        return;
    }

    fetch("api.php?action=login",{
        method:"POST",
        headers:{"Content-Type":"application/x-www-form-urlencoded"},
        body:`username=${encodeURIComponent(username)}&password=${encodeURIComponent(password)}`
    })
    .then(res=>res.json())
    .then(data=>{
        if(data.status==="success"){
            document.getElementById("loginPage").style.display="none";
            document.getElementById("registerPage").style.display="none";
            document.getElementById("app").style.display="block";
            document.getElementById("loggedUser").innerText = data.username;
            alert("Successfully logged in");
            loadPosts();
        }else if(data.status==="wrong"){
            alert("Wrong password");
        }else if(data.status==="not_found"){
            alert("User not found. Please register first.");
        }else{
            alert("Login Failed");
        }
    });
}

function handleRegister(){
    let username = document.getElementById("registerUsername").value.trim();
    let email = document.getElementById("registerEmail").value.trim();
    let password = document.getElementById("registerPassword").value;

    if(!username || !email || !password){
        alert("Please enter username, email and password.");
        return;
    }

    const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if(!emailPattern.test(email)){
        alert("Please enter a valid email address.");
        return;
    }

    fetch("api.php?action=register",{
        method:"POST",
        headers:{"Content-Type":"application/x-www-form-urlencoded"},
        body:`username=${encodeURIComponent(username)}&email=${encodeURIComponent(email)}&password=${encodeURIComponent(password)}`
    })
    .then(res=>res.json())
    .then(data=>{
        if(data.status==="registered"){
            alert("Registration successful. Please login.");
            document.getElementById("registerUsername").value = "";
            document.getElementById("registerEmail").value = "";
            document.getElementById("registerPassword").value = "";
            showLoginPage();
        }else if(data.status==="exists"){
            alert("Username already exists. Please login.");
        }else{
            alert("Register Failed");
        }
    });
}

function showRegisterPage(){
    document.getElementById("loginPage").style.display = "none";
    document.getElementById("registerPage").style.display = "flex";
}

function showLoginPage(){
    document.getElementById("registerPage").style.display = "none";
    document.getElementById("loginPage").style.display = "flex";
}

function uploadPost(){
    let file = document.getElementById("imageInput").files[0];
    let caption = document.getElementById("caption").value;

    if(!file){
        alert("Please select an image first.");
        return;
    }

    const formData = new FormData();
    formData.append("caption", caption);
    formData.append("imageFile", file);

    fetch("api.php?action=add_post",{
        method:"POST",
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if(data.status !== "success"){
            alert(data.message || "Post upload failed");
            return;
        }
        document.getElementById("imageInput").value = "";
        document.getElementById("caption").value = "";
        loadPosts();
    })
    .catch(() => alert("Post upload failed"));
}

function loadPosts(){
    fetch("api.php?action=get_posts")
    .then(res=>res.json())
    .then(data=>{
        let container = document.getElementById("postsContainer");
        container.innerHTML="";

        data.forEach(post=>{
            let commentsHTML="";
            (post.comments || []).forEach(c=>{
                commentsHTML+=`<p><b>${escapeHtml(c.username)}:</b> ${escapeHtml(c.comment)}</p>`;
            });

            const imageSrc = resolveImageSrc(post.image);
            const imageHTML = imageSrc
                ? `<img src="${imageSrc}" onerror="this.style.display='none'">`
                : "";

            container.innerHTML+=`
            <div class="post-card">
                ${imageHTML}
                <div class="post-content">
                    <b>${escapeHtml(post.username)}</b>
                    <p>${escapeHtml(post.caption)}</p>
                    <div class="post-actions">
                        <i class="fa-solid fa-heart" onclick="likePost(${post.id})"></i>
                        <span>${post.like_count} likes</span>
                    </div>
                    <div class="comments">
                        ${commentsHTML}
                        <input type="text" placeholder="Add comment..." 
                        onkeypress="if(event.key==='Enter'){addComment(${post.id}, this.value)}">
                    </div>
                </div>
            </div>`;
        });
    })
    .catch(()=>{
        document.getElementById("postsContainer").innerHTML = "<p>Could not load posts.</p>";
    });
}

function resolveImageSrc(image){
    const value = String(image || "").trim();
    if(!value){
        return "";
    }
    if(
        value.startsWith("data:image") ||
        value.startsWith("http://") ||
        value.startsWith("https://") ||
        value.startsWith("/")
    ){
        return value;
    }
    if(value.startsWith("uploads/")){
        return value;
    }
    return `uploads/${value}`;
}

function escapeHtml(value){
    return String(value ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#39;");
}

function likePost(id){
    fetch("api.php?action=like_post",{
        method:"POST",
        headers:{"Content-Type":"application/x-www-form-urlencoded"},
        body:`post_id=${id}`
    }).then(()=>loadPosts());
}

function addComment(id,text){
    fetch("api.php?action=add_comment",{
        method:"POST",
        headers:{"Content-Type":"application/x-www-form-urlencoded"},
        body:`post_id=${id}&comment=${text}`
    }).then(()=>loadPosts());
}

function showMessages(){
    document.getElementById("homePage").style.display="none";
    document.getElementById("messagePage").style.display="block";
    loadChatUsers();
    startMessagePolling();
}

function showHomePage(){
    document.getElementById("messagePage").style.display="none";
    document.getElementById("homePage").style.display="block";
    stopMessagePolling();
}

function sendMessage(){
    let receiver = document.getElementById("receiverUsername").value.trim() || currentChatUser;
    let message = document.getElementById("messageText").value.trim();

    if(!receiver){
        alert("Select a user or enter receiver username.");
        return;
    }
    if(!message){
        alert("Type a message.");
        return;
    }

    fetch("api.php?action=send_message",{
        method:"POST",
        headers:{"Content-Type":"application/x-www-form-urlencoded"},
        body:`receiver_username=${encodeURIComponent(receiver)}&message=${encodeURIComponent(message)}`
    })
    .then(res=>res.json())
    .then(data=>{
        if(data.status !== "success"){
            alert(data.message || "Message not sent");
            return;
        }
        document.getElementById("messageText").value = "";
        if(!currentChatUser){
            currentChatUser = receiver;
        }
        document.getElementById("receiverUsername").value = currentChatUser;
        document.getElementById("chatWithLabel").innerText = `Chat with @${currentChatUser}`;
        loadConversation();
        loadChatUsers();
    });
}

function logout(){
    stopMessagePolling();
    location.reload();
}

let currentChatUser = "";
let messagePollTimer = null;

function startMessagePolling(){
    stopMessagePolling();
    messagePollTimer = setInterval(()=>{
        const page = document.getElementById("messagePage");
        if(page && page.style.display !== "none"){
            if(currentChatUser){
                loadConversation(true);
            }
            loadChatUsers(true);
        }
    }, 5000);
}

function stopMessagePolling(){
    if(messagePollTimer){
        clearInterval(messagePollTimer);
        messagePollTimer = null;
    }
}

function loadChatUsers(silent = false){
    fetch("api.php?action=get_chat_users")
    .then(res=>res.json())
    .then(users=>{
        const list = document.getElementById("onlineUsers");
        if(!list){
            return;
        }
        list.innerHTML = "";

        if(!Array.isArray(users) || users.length === 0){
            list.innerHTML = "<p class='empty-chat'>No users available</p>";
            return;
        }

        users.forEach(user=>{
            const activeClass = currentChatUser === user.username ? "active" : "";
            const onlineClass = user.online ? "online" : "offline";
            const preview = escapeHtml(user.last_message || "No messages yet");

            list.innerHTML += `
                <button class="chat-user-item ${activeClass}" onclick="startChat('${escapeJs(user.username)}')">
                    <span class="dot ${onlineClass}"></span>
                    <span class="chat-user-name">@${escapeHtml(user.username)}</span>
                    <small class="chat-user-preview">${preview}</small>
                </button>
            `;
        });

        if(!currentChatUser && users[0]){
            startChat(users[0].username);
        }
    })
    .catch(()=>{
        if(!silent){
            alert("Could not load user list");
        }
    });
}

function startChat(username){
    currentChatUser = username;
    document.getElementById("receiverUsername").value = username;
    document.getElementById("chatWithLabel").innerText = `Chat with @${username}`;
    loadConversation();
    loadChatUsers(true);
}

function loadConversation(silent = false){
    if(!currentChatUser){
        return;
    }

    fetch(`api.php?action=get_messages&with_user=${encodeURIComponent(currentChatUser)}`)
    .then(res=>res.json())
    .then(messages=>{
        const list = document.getElementById("messageList");
        if(!list){
            return;
        }

        list.innerHTML = "";

        if(!Array.isArray(messages) || messages.length === 0){
            list.innerHTML = "<p class='empty-chat'>No messages yet. Start chatting.</p>";
            return;
        }

        messages.forEach(msg=>{
            const rowClass = msg.is_mine ? "sent" : "received";
            const time = msg.created_at ? escapeHtml(msg.created_at) : "";
            const actions = msg.is_mine ? `
                <div class="msg-actions">
                    <button type="button" onclick="editMessage(${msg.id}, '${escapeJs(msg.message)}')">Edit</button>
                    <button type="button" onclick="deleteMessage(${msg.id})">Delete</button>
                </div>
            ` : "";

            list.innerHTML += `
                <div class="message-row ${rowClass}">
                    <div class="message-bubble">
                        <p>${escapeHtml(msg.message)}</p>
                        <small>${time}</small>
                        ${actions}
                    </div>
                </div>
            `;
        });

        list.scrollTop = list.scrollHeight;
    })
    .catch(()=>{
        if(!silent){
            alert("Could not load conversation");
        }
    });
}

function editMessage(id, oldText){
    const updated = prompt("Edit message:", oldText);
    if(updated === null){
        return;
    }
    const value = updated.trim();
    if(!value){
        alert("Message cannot be empty.");
        return;
    }

    fetch("api.php?action=edit_message",{
        method:"POST",
        headers:{"Content-Type":"application/x-www-form-urlencoded"},
        body:`message_id=${encodeURIComponent(id)}&message=${encodeURIComponent(value)}`
    })
    .then(res=>res.json())
    .then(data=>{
        if(data.status !== "success"){
            alert(data.message || "Edit failed");
            return;
        }
        loadConversation();
        loadChatUsers(true);
    });
}

function deleteMessage(id){
    const ok = confirm("Delete this message?");
    if(!ok){
        return;
    }

    fetch("api.php?action=delete_message",{
        method:"POST",
        headers:{"Content-Type":"application/x-www-form-urlencoded"},
        body:`message_id=${encodeURIComponent(id)}`
    })
    .then(res=>res.json())
    .then(data=>{
        if(data.status !== "success"){
            alert(data.message || "Delete failed");
            return;
        }
        loadConversation();
        loadChatUsers(true);
    });
}

function escapeJs(value){
    return String(value ?? "")
        .replace(/\\/g, "\\\\")
        .replace(/'/g, "\\'")
        .replace(/"/g, '\\"')
        .replace(/\r/g, "\\r")
        .replace(/\n/g, "\\n");
}

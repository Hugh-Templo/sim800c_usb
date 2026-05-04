<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIM800C SMS Console</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <div class="layout">
        <aside class="sidebar">
            <div class="sidebar-header">Connected to: <span id="connectedTo"></span></div>
            <div class="sidebar-top">
                <div class="brand">SIM800C Messages</div>
                <button id="composeBtn" class="compose-btn" title="Compose new message" aria-label="Compose new message">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M4 19.5V15l10.7-10.7a1.5 1.5 0 0 1 2.1 0l2.9 2.9a1.5 1.5 0 0 1 0 2.1L9 20H4zm2-2h2.2l9.9-9.9-2.2-2.2L6 15.2v2.3zM3 22h18v-2H3v2z"/>
                    </svg>
                </button>
            </div>
            <div class="sidebar-title">Numbers</div>
            <div id="threadList" class="thread-list"></div>
        </aside>

        <main class="chat-panel">
            <header class="chat-header">
                <div>
                    <h1 id="chatTitle">No Number Selected</h1>
                    <p class="muted">Sent and received messages from SIM card</p>
                </div>
                <button id="refreshBtn" class="btn btn-secondary">Refresh</button>
            </header>

            <section id="messages" class="messages"></section>

            <form id="sendForm" class="composer">
                <input id="phoneInput" type="text" placeholder="Recipient number (e.g. +639XXXXXXXXX)" />
                <textarea id="messageInput" placeholder="Type message..." required></textarea>
                <button class="btn btn-primary" type="submit">Send</button>
            </form>
        </main>
    </div>

    <script src="assets/app.js"></script>
</body>
</html>


const threadListEl = document.getElementById("threadList");
const messagesEl = document.getElementById("messages");
const chatTitleEl = document.getElementById("chatTitle");
const phoneInputEl = document.getElementById("phoneInput");
const messageInputEl = document.getElementById("messageInput");
const sendFormEl = document.getElementById("sendForm");
const refreshBtnEl = document.getElementById("refreshBtn");
const connectedToEl = document.getElementById("connectedTo");
const composeBtnEl = document.getElementById("composeBtn");

let currentPhone = "";
let refreshTimer = null;
let isComposingNew = false;

function formatTime(value) {
  if (!value) return "";
  const dt = new Date(value.replace(" ", "T"));
  if (Number.isNaN(dt.getTime())) return value;
  return dt.toLocaleString();
}

function renderThreads(threads) {
  if (!threads.length) {
    threadListEl.innerHTML = `<div class="empty">No messages found yet.</div>`;
    return;
  }

  threadListEl.innerHTML = threads
    .map((thread) => {
      const activeClass = thread.phone_number === currentPhone ? "active" : "";
      return `
        <div class="thread-item ${activeClass}" data-phone="${thread.phone_number}">
          <div class="thread-phone">${thread.phone_number}</div>
          <div class="thread-preview">${thread.last_message || "-"}</div>
        </div>
      `;
    })
    .join("");

  document.querySelectorAll(".thread-item").forEach((item) => {
    item.addEventListener("click", () => {
      const phone = item.getAttribute("data-phone");
      isComposingNew = false;
      loadData(phone);
    });
  });
}

function renderMessages(messages) {
  if (!messages.length) {
    messagesEl.innerHTML = `<div class="empty">No messages for this number.</div>`;
    return;
  }

  messagesEl.innerHTML = messages
    .map((msg) => {
      const cls = msg.direction === "incoming" ? "incoming" : "outgoing";
      return `
        <article class="message ${cls}">
          <div>${escapeHtml(msg.content)}</div>
          <div class="meta">${msg.direction.toUpperCase()} • ${escapeHtml(
            msg.status
          )} • ${formatTime(msg.created_at)}</div>
        </article>
      `;
    })
    .join("");

  messagesEl.scrollTop = messagesEl.scrollHeight;
}

function escapeHtml(value) {
  return String(value)
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll('"', "&quot;")
    .replaceAll("'", "&#039;");
}

function renderDeviceStatus(device) {
  if (!connectedToEl) return;
  if (!device || !device.connected) {
    const reason = device?.last_error ? ` (${escapeHtml(device.last_error)})` : "";
    connectedToEl.innerHTML = `<span class="status-pill status-offline">Disconnected${reason}</span>`;
    return;
  }

  const target = escapeHtml(device.connected_to || "SIM800C");
  connectedToEl.innerHTML = `<span class="status-pill status-online">${target}</span>`;
}

async function loadData(phone = currentPhone) {
  const requestedPhone = isComposingNew ? "" : phone;
  const query = requestedPhone ? `?phone=${encodeURIComponent(requestedPhone)}` : "";
  const response = await fetch(`api/messages.php${query}`);
  const payload = await response.json();

  if (!payload.ok) return;

  renderDeviceStatus(payload.device);
  renderThreads(payload.threads || []);

  if (isComposingNew) {
    chatTitleEl.textContent = "New Message";
    renderMessages([]);
    return;
  }

  currentPhone = payload.selectedPhone || "";
  chatTitleEl.textContent = currentPhone || "No Number Selected";
  phoneInputEl.value = currentPhone;
  renderMessages(payload.messages || []);
}

async function sendMessage(event) {
  event.preventDefault();
  const phone = phoneInputEl.value.trim();
  const content = messageInputEl.value.trim();
  if (!phone || !content) return;

  const response = await fetch("api/send.php", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ phone_number: phone, content }),
  });
  const payload = await response.json();

  if (!payload.ok) {
    alert(payload.error || "Failed to queue message.");
    return;
  }

  isComposingNew = false;
  messageInputEl.value = "";
  await loadData(phone);
}

function startCompose() {
  isComposingNew = true;
  currentPhone = "";
  chatTitleEl.textContent = "New Message";
  phoneInputEl.value = "";
  messageInputEl.value = "";
  messagesEl.innerHTML = `<div class="empty">Write a number and message, then click Send.</div>`;
  document.querySelectorAll(".thread-item.active").forEach((el) => el.classList.remove("active"));
  phoneInputEl.focus();
}

sendFormEl.addEventListener("submit", sendMessage);
refreshBtnEl.addEventListener("click", () => loadData(currentPhone));
if (composeBtnEl) {
  composeBtnEl.addEventListener("click", startCompose);
}

loadData();
refreshTimer = setInterval(() => loadData(currentPhone), 4000);


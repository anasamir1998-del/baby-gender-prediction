// ============ CONFIG ============
let MAIN_BABY_NAME = "";
let SUB_BABY_NAME = "";

// ============ API CONFIG ============
const API_BASE = 'api';

function extractEventSlug() {
    const fromQuery = urlParams.get('event');
    if (fromQuery) return fromQuery;
    const match = window.location.pathname.match(/\/e\/([a-zA-Z0-9_-]+)(?:\/|$)/);
    return match ? match[1] : null;
}

// ============ EVENT DYNAMICS ============
const urlParams = new URLSearchParams(window.location.search);
const isDemoMode = urlParams.get('demo') === '1';
const eventSlug = isDemoMode ? 'demo' : extractEventSlug();
const encodedSlug = eventSlug ? encodeURIComponent(eventSlug) : '';
let eventData = null;
let cachedCustomCardImage = null;
let serverTimeOffset = 0; // server_time_ms - Date.now()
let lastChatId = 0;
let lastReactionId = 0;
let isPollingActive = false;

if (!eventSlug && !isDemoMode) {
    window.location.href = 'landing.html';
}

const STORAGE_KEYS = {
    presence: `presenceSessionId_${eventSlug || 'demo'}`,
    prediction: `celebPrediction_${eventSlug || 'demo'}`,
    visitor: `celebVisitor_${eventSlug || 'demo'}`,
    chatSender: `chatSenderId_${eventSlug || 'demo'}`
};

function escapeHTML(str) {
    return String(str ?? '').replace(/[&<>'"]/g, tag => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        "'": '&#39;',
        '"': '&quot;'
    }[tag] || tag));
}

function parseTargetDate(dateStr, isoStr) {
    if (isoStr) {
        const isoDate = new Date(isoStr);
        if (!isNaN(isoDate.getTime())) return isoDate;
    }
    if (!dateStr) return new Date(Date.now() + 3600000);
    const normalized = String(dateStr).trim().replace(' ', 'T');
    const parsed = new Date(normalized);
    if (!isNaN(parsed.getTime())) return parsed;
    return new Date(Date.now() + 3600000);
}

function getSyncedNow() {
    return Date.now() + serverTimeOffset;
}

// ============ LIVE PRESENCE (VIEWERS COUNT) ============
const liveViewersBadge = document.getElementById('liveViewersBadge');
const liveViewersCount = document.getElementById('liveViewersCount');

let mySessionId = localStorage.getItem(STORAGE_KEYS.presence);
if (!mySessionId) {
    mySessionId = 'sess_' + Math.random().toString(36).substr(2, 12);
    localStorage.setItem(STORAGE_KEYS.presence, mySessionId);
}

function startPresenceTracking() {
    if (!liveViewersBadge || !liveViewersCount || !encodedSlug || isDemoMode) return;

    async function sendHeartbeat() {
        try {
            await fetch(`${API_BASE}/presence.php?slug=${encodedSlug}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ sessionId: mySessionId })
            });
        } catch (e) {
            console.log('Presence heartbeat error:', e);
        }
    }

    sendHeartbeat();
    setInterval(sendHeartbeat, 25000);

    function leavePresence() {
        navigator.sendBeacon(
            `${API_BASE}/presence.php?slug=${encodedSlug}&action=leave&session=${encodeURIComponent(mySessionId)}`,
            ''
        );
    }
    window.addEventListener('pagehide', leavePresence);
    window.addEventListener('beforeunload', leavePresence);
}

// Suspense messages - dramatic & teasing (default)
const DEFAULT_INTRO_MESSAGES = [
    { text: "⏳ خلص الوقت!", delay: 3500 },
    { text: "اللحظة اللي ننتظرها من زمان... <span class='emoji-fix'>🔥</span>", delay: 3500 },
    { text: "يا ترى ولد ولا بنت؟ <span class='emoji-fix'>🤔</span>", delay: 3500 },
    { text: "نبضات القلب تزيد... <span class='emoji-fix'>💓</span>", delay: 3500 },
    { text: "تتوقعون إحساسكم بمحله؟ <span class='emoji-fix'>✨</span>", delay: 3500 },
    { text: "ترقبوا الخبر الزين... <span class='emoji-fix'>🚀</span>", delay: 3500 },
    { text: "جاهزيييين؟؟ <span class='emoji-fix'>😍</span>", delay: 3500 }
];

const DEMO_INTRO_MESSAGES = [
    { text: "⏳ خلص الوقت! (معاينة تجريبية)", delay: 1800 },
    { text: "نبضات القلب تزيد... <span class='emoji-fix'>💓</span>", delay: 1800 },
    { text: "جاهزيييين؟؟ <span class='emoji-fix'>😍</span>", delay: 1800 }
];

const COUNTDOWN_MESSAGES = [
    { text: "<span class='huge-countdown'>10</span>", delay: 1000 },
    { text: "<span class='huge-countdown'>9</span>", delay: 1000 },
    { text: "<span class='huge-countdown'>8</span>", delay: 1000 },
    { text: "<span class='huge-countdown'>7</span>", delay: 1000 },
    { text: "<span class='huge-countdown'>6</span>", delay: 1000 },
    { text: "<span class='huge-countdown'>5</span>", delay: 1000 },
    { text: "<span class='huge-countdown'>4</span>", delay: 1000 },
    { text: "<span class='huge-countdown'>3</span>", delay: 1000 },
    { text: "<span class='huge-countdown'>2</span>", delay: 1000 },
    { text: "<span class='huge-countdown'>1</span>", delay: 1000 }
];

const DEMO_COUNTDOWN_MESSAGES = [
    { text: "<span class='huge-countdown'>3</span>", delay: 900 },
    { text: "<span class='huge-countdown'>2</span>", delay: 900 },
    { text: "<span class='huge-countdown'>1</span>", delay: 900 }
];

// ============ DOM ============
const welcomePage = document.getElementById('welcomePage');
const countdownPage = document.getElementById('countdownPage');
const suspensePage = document.getElementById('suspensePage');
const revealPage = document.getElementById('revealPage');

const boyBtn = document.getElementById('boyBtn');
const girlBtn = document.getElementById('girlBtn');
const nameWrap = document.getElementById('nameWrap');
const visitorName = document.getElementById('visitorName');
const enterBtn = document.getElementById('enterBtn');

const cdDays = document.getElementById('cdDays');
const cdHours = document.getElementById('cdHours');
const cdMinutes = document.getElementById('cdMinutes');
const cdSeconds = document.getElementById('cdSeconds');
const yourPredLabel = document.getElementById('yourPredLabel');
const suspenseText = document.getElementById('suspenseText');

const revealName = document.getElementById('revealName');

const adminPanel = document.getElementById('adminPanel');
const targetDateInput = document.getElementById('targetDateInput');
const saveTargetBtn = document.getElementById('saveTargetBtn');
const closeAdminBtn = document.getElementById('closeAdminBtn');

const heartbeatSnd = document.getElementById('heartbeatSnd');
const popSnd = document.getElementById('popSnd');
const cheerSnd = document.getElementById('cheerSnd');
const suspenseMusic = document.getElementById('suspenseMusic');
const countdownSnd = document.getElementById('countdownSnd');

const boyPercent = document.getElementById('boyPercent');
const boyFill = document.getElementById('boyFill');
const girlPercent = document.getElementById('girlPercent');
const girlFill = document.getElementById('girlFill');

const balloonContainer = document.getElementById('balloonContainer');
const balloon = document.getElementById('balloon');
const revealContent = document.getElementById('revealContent');

const tvModeBtn = document.getElementById('tvModeBtn');
const tvQrCard = document.getElementById('tvQrCard');
const tvQrCode = document.getElementById('tvQrCode');
const demoBanner = document.getElementById('demoBanner');
const keepsakeBadge = document.getElementById('keepsakeBadge');
const triviaBox = document.getElementById('triviaBox');
const triviaScoreBadge = document.getElementById('triviaScoreBadge');
const triviaQuestionText = document.getElementById('triviaQuestionText');
const triviaOptions = document.getElementById('triviaOptions');
const triviaFeedback = document.getElementById('triviaFeedback');

function isMusicEnabled() {
    return !(eventData && eventData.music_enabled === false);
}

function applyMusicPreference() {
    const enabled = isMusicEnabled();
    const stBtn = document.getElementById('soundToggle');
    if (!enabled) {
        [heartbeatSnd, cheerSnd, suspenseMusic, popSnd, countdownSnd].forEach(s => {
            if (s) {
                try {
                    s.pause();
                    s.muted = true;
                } catch (e) {}
            }
        });
        if (stBtn) stBtn.style.display = 'none';
        if (audioOverlay) audioOverlay.style.display = 'none';
    }
}

function applyKeepsakeMode(isKeepsake) {
    if (!isKeepsake) return;
    document.body.classList.add('keepsake-mode');
    if (keepsakeBadge) keepsakeBadge.style.display = 'inline-flex';
}

let triviaList = [];
let triviaIdx = 0;
let triviaScore = 0;
let triviaAnsweredCurrent = false;

function initTrivia() {
    if (!triviaBox || !triviaQuestionText || !triviaOptions || !triviaFeedback || !triviaScoreBadge) return;
    let raw = eventData ? eventData.trivia_questions : null;
    if (typeof raw === 'string') {
        try {
            raw = JSON.parse(raw);
        } catch (e) {
            raw = null;
        }
    }
    if (!Array.isArray(raw) || raw.length === 0) {
        triviaBox.style.display = 'none';
        return;
    }

    triviaList = raw.filter(q => q && q.question && Array.isArray(q.options) && q.options.length >= 2);
    if (triviaList.length === 0) {
        triviaBox.style.display = 'none';
        return;
    }

    triviaIdx = 0;
    triviaScore = 0;
    triviaBox.style.display = 'block';
    renderTriviaQuestion();
}

function renderTriviaQuestion() {
    if (!triviaList.length) return;
    triviaAnsweredCurrent = false;
    triviaScoreBadge.textContent = `${triviaScore} / ${triviaList.length}`;
    triviaFeedback.innerHTML = '';

    if (triviaIdx >= triviaList.length) {
        triviaQuestionText.textContent = `🎉 أحسنت! أنهيت المسابقة بنتيجة ${triviaScore} من ${triviaList.length}`;
        triviaOptions.innerHTML = '';
        const replayBtn = document.createElement('button');
        replayBtn.type = 'button';
        replayBtn.className = 'trivia-next-btn';
        replayBtn.textContent = '🔄 أعد المسابقة';
        replayBtn.onclick = () => {
            triviaIdx = 0;
            triviaScore = 0;
            renderTriviaQuestion();
        };
        triviaFeedback.appendChild(replayBtn);
        return;
    }

    const q = triviaList[triviaIdx];
    triviaQuestionText.textContent = `(${triviaIdx + 1}/${triviaList.length}) ${q.question}`;
    triviaOptions.innerHTML = '';

    q.options.forEach((optText, optIdx) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'trivia-opt-btn';
        btn.textContent = optText;
        btn.onclick = () => {
            if (triviaAnsweredCurrent) return;
            triviaAnsweredCurrent = true;
            const correctIdx = Number(q.correct) || 0;
            const allBtns = triviaOptions.querySelectorAll('.trivia-opt-btn');
            allBtns.forEach((b, i) => {
                b.disabled = true;
                if (i === correctIdx) b.classList.add('correct');
            });

            const msgSpan = document.createElement('span');
            if (optIdx === correctIdx) {
                triviaScore++;
                triviaScoreBadge.textContent = `${triviaScore} / ${triviaList.length}`;
                msgSpan.textContent = '✅ إجابة صحيحة! بطل!';
            } else {
                btn.classList.add('wrong');
                msgSpan.textContent = '😅 حظاً أوفر في السؤال التالي!';
            }

            const nextBtn = document.createElement('button');
            nextBtn.type = 'button';
            nextBtn.className = 'trivia-next-btn';
            nextBtn.textContent = triviaIdx + 1 < triviaList.length ? 'السؤال التالي ⬅' : 'عرض النتيجة 🏆';
            nextBtn.onclick = () => {
                triviaIdx++;
                renderTriviaQuestion();
            };

            triviaFeedback.innerHTML = '';
            triviaFeedback.appendChild(msgSpan);
            triviaFeedback.appendChild(nextBtn);
        };
        triviaOptions.appendChild(btn);
    });
}

// ============ LIVE CHAT DOM ============
const liveChatWrapper = document.getElementById('liveChatWrapper');
const liveChatMessages = document.getElementById('liveChatMessages');
const liveChatInput = document.getElementById('liveChatInput');
const liveChatSendBtn = document.getElementById('liveChatSendBtn');
const chatToggleBtn = document.getElementById('chatToggleBtn');

// ============ AUDIO ENGINE ============
let isAudioUnlocked = false;
const audioUnlockResolvers = [];
const audioOverlay = document.getElementById('audioOverlay');
const activateAudioBtn = document.getElementById('activateAudioBtn');

async function unlockAudio() {
    if (!isMusicEnabled()) {
        isAudioUnlocked = true;
        applyMusicPreference();
        while (audioUnlockResolvers.length > 0) {
            const resolve = audioUnlockResolvers.shift();
            resolve();
        }
        return;
    }

    if (isAudioUnlocked) {
        while (audioUnlockResolvers.length > 0) {
            const resolve = audioUnlockResolvers.shift();
            resolve();
        }
        return;
    }

    const otherSounds = [heartbeatSnd, cheerSnd, popSnd, countdownSnd];
    for (const s of otherSounds) {
        if (s) {
            try {
                s.muted = false;
                await s.play();
                s.pause();
                s.currentTime = 0;
            } catch (e) {
                console.log("Silent unlock failed for:", s.id, e);
            }
        }
    }

    isAudioUnlocked = true;
    if (audioOverlay) audioOverlay.style.display = 'none';

    const soundToggle = document.getElementById('soundToggle');
    if (soundToggle) soundToggle.style.display = 'flex';

    if (suspenseMusic) {
        try {
            suspenseMusic.muted = false;
            suspenseMusic.currentTime = 0;
            await suspenseMusic.play();
        } catch (e) {
            console.log("Music play error:", e);
        }
    }

    while (audioUnlockResolvers.length > 0) {
        const resolve = audioUnlockResolvers.shift();
        resolve();
    }
}

if (activateAudioBtn) {
    activateAudioBtn.onclick = () => unlockAudio();
}

// ============ FULLSCREEN, TV MODE & SOUND TOGGLE ============
const fullscreenBtn = document.getElementById('fullscreenBtn');
const soundToggle = document.getElementById('soundToggle');

let isTvQrRendered = false;
function getGuestVotingUrl() {
    if (isDemoMode) {
        return window.location.href;
    }
    const host = window.location.host;
    const isLocal = host.includes('localhost') || host.includes('127.0.0.1');
    if (isLocal) {
        const parts = window.location.pathname.split('/');
        parts.pop();
        return `${window.location.protocol}//${host}${parts.join('/')}/index.html?event=${encodedSlug}`;
    }
    const basePath = window.location.pathname.includes('/public/') ? '/public' : '';
    return `${window.location.protocol}//${host}${basePath}/e/${encodedSlug}`;
}

if (tvModeBtn) {
    tvModeBtn.addEventListener('click', () => {
        const active = document.body.classList.toggle('tv-mode');
        if (tvQrCard) tvQrCard.style.display = active ? 'block' : 'none';
        if (active && !isTvQrRendered && tvQrCode && typeof QRCode !== 'undefined') {
            tvQrCode.innerHTML = '';
            new QRCode(tvQrCode, {
                text: getGuestVotingUrl(),
                width: 130,
                height: 130,
                colorDark: '#1e1b4b',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
            isTvQrRendered = true;
        }
    });
}

if (fullscreenBtn) {
    fullscreenBtn.onclick = () => {
        const docEl = document.documentElement;
        const requestFs = docEl.requestFullscreen || docEl.webkitRequestFullscreen || docEl.mozRequestFullScreen || docEl.msRequestFullscreen;
        const exitFs = document.exitFullscreen || document.webkitExitFullscreen || document.mozCancelFullScreen || document.msExitFullscreen;

        if (!document.fullscreenElement && !document.webkitFullscreenElement && !document.mozFullScreenElement && !document.msFullscreenElement) {
            if (requestFs) {
                requestFs.call(docEl).catch(err => console.log(`Error: ${err.message}`));
                fullscreenBtn.querySelector('.icon').textContent = '❐';
            } else {
                alert("عذراً، خاصية ملء الشاشة غير مدعومة في متصفح الآيفون. يرجى استخدام خاصية 'إضافة إلى الشاشة الرئيسية' (Add to Home Screen) من قائمة المشاركة للحصول على تجربة كاملة.");
            }
        } else {
            if (exitFs) {
                exitFs.call(document);
                fullscreenBtn.querySelector('.icon').textContent = '⛶';
            }
        }
    };
}

if (soundToggle) {
    soundToggle.onclick = () => {
        const isMuted = suspenseMusic.muted;
        [heartbeatSnd, cheerSnd, suspenseMusic, popSnd, countdownSnd].forEach(s => {
            if (s) s.muted = !isMuted;
        });
        soundToggle.classList.toggle('active', isMuted);
        soundToggle.querySelector('.icon').textContent = isMuted ? '🔊' : '🔇';
    };
}

// ============ STATE & UNIFIED POLLING ============
let selectedGender = null;
let countdownInterval = null;
let isSuspenseStarted = false;
let globalTargetDate = new Date(Date.now() + 3600000);
let currentTargetDateRaw = null;

function renderStats(stats) {
    if (!stats || !boyPercent || !boyFill || !girlPercent || !girlFill) return;
    const total = parseInt(stats.total) || 0;
    const boys = parseInt(stats.boys) || 0;

    if (total === 0) {
        boyPercent.textContent = '0%';
        boyFill.style.width = '0%';
        girlPercent.textContent = '0%';
        girlFill.style.width = '0%';
        return;
    }

    const boyP = Math.round((boys / total) * 100);
    const girlP = 100 - boyP;

    boyPercent.textContent = `${boyP}%`;
    boyFill.style.width = `${boyP}%`;
    girlPercent.textContent = `${girlP}%`;
    girlFill.style.width = `${girlP}%`;
}

function updateRevealNamesIfNeeded() {
    if (!revealPage || !revealPage.classList.contains('active') || !revealName) return;

    let mainNode = revealName.querySelector('.main-name-reveal');
    let subNode = revealName.querySelector('.sub-name-reveal');
    if (!mainNode || !subNode) {
        revealName.innerHTML = '';
        mainNode = document.createElement('div');
        mainNode.className = 'main-name-reveal';
        subNode = document.createElement('div');
        subNode.className = 'sub-name-reveal';
        revealName.appendChild(mainNode);
        revealName.appendChild(subNode);
    }

    if (mainNode.textContent.trim() !== MAIN_BABY_NAME) {
        mainNode.textContent = MAIN_BABY_NAME;
    }
    if (subNode.textContent.trim() !== SUB_BABY_NAME) {
        subNode.textContent = SUB_BABY_NAME;
    }
}

async function pollAll() {
    if (!encodedSlug || isDemoMode) return;
    try {
        const res = await fetch(`${API_BASE}/poll.php?slug=${encodedSlug}&after_chat=${lastChatId}&after_reaction=${lastReactionId}`);
        const data = await res.json();

        if (!data.success) {
            if (data.status === 'expired') {
                showExpiredOverlay();
            }
            return;
        }

        if (typeof data.server_time_ms === 'number') {
            serverTimeOffset = data.server_time_ms - Date.now();
        }

        if (liveViewersBadge && liveViewersCount && typeof data.viewers === 'number') {
            liveViewersCount.textContent = String(data.viewers);
            liveViewersBadge.style.display = 'inline-flex';
        }

        if (data.stats) {
            renderStats(data.stats);
        }

        if (data.reveal_mode) {
            eventData = { ...(eventData || {}), reveal_mode: data.reveal_mode };
        }

        if (typeof data.music_enabled !== 'undefined') {
            eventData = { ...(eventData || {}), music_enabled: data.music_enabled };
            applyMusicPreference();
        }

        if (data.keepsake_mode) {
            applyKeepsakeMode(true);
        }

        if (Array.isArray(data.chat)) {
            data.chat.forEach(msg => {
                const msgId = parseInt(msg.id) || 0;
                if (msgId > lastChatId) {
                    addMessageToUI(msg);
                    lastChatId = msgId;
                }
            });
        }

        if (Array.isArray(data.reactions)) {
            data.reactions.forEach(r => {
                const rId = parseInt(r.id) || 0;
                if (rId > lastReactionId) {
                    spawnFloatingEmoji(r.emoji);
                    lastReactionId = rId;
                }
            });
        }

        if (data.target_date !== currentTargetDateRaw) {
            currentTargetDateRaw = data.target_date;
            globalTargetDate = parseTargetDate(data.target_date, data.target_date_iso);
            if (countdownPage.classList.contains('active')) {
                clearInterval(countdownInterval);
                startCountdown();
            }
        }

        if (data.is_revealed && data.reveal) {
            eventData = { ...(eventData || {}), ...data.reveal, is_revealed: true };
            MAIN_BABY_NAME = (data.reveal.baby_name || '').trim();
            SUB_BABY_NAME = (data.reveal.sub_baby_name || '').trim();
            applyGenderStyles();
            updateRevealNamesIfNeeded();
        }
    } catch (e) {
        console.log('Unified poll error:', e);
    }
}

function startUnifiedPolling() {
    if (isPollingActive || isDemoMode) return;
    isPollingActive = true;
    pollAll();
    setInterval(pollAll, 3000);
}

// ============ PARTICLE BACKGROUND ============
const canvas = document.getElementById('particleCanvas');
const ctx = canvas.getContext('2d');
let particles = [];

function resizeCanvas() {
    canvas.width = window.innerWidth;
    canvas.height = window.innerHeight;
}
window.addEventListener('resize', resizeCanvas);
resizeCanvas();

function createParticles() {
    particles = [];
    const count = Math.min(60, Math.floor(window.innerWidth / 20));
    for (let i = 0; i < count; i++) {
        particles.push({
            x: Math.random() * canvas.width,
            y: Math.random() * canvas.height,
            size: Math.random() * 3 + 1,
            speedX: (Math.random() - 0.5) * 0.5,
            speedY: (Math.random() - 0.5) * 0.5,
            opacity: Math.random() * 0.4 + 0.1,
            hue: Math.random() * 60 + 280
        });
    }
}
createParticles();

function drawParticles() {
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    particles.forEach(p => {
        ctx.beginPath();
        ctx.arc(p.x, p.y, p.size, 0, Math.PI * 2);
        ctx.fillStyle = `hsla(${p.hue}, 80%, 70%, ${p.opacity})`;
        ctx.fill();
        p.x += p.speedX;
        p.y += p.speedY;
        if (p.x < 0) p.x = canvas.width;
        if (p.x > canvas.width) p.x = 0;
        if (p.y < 0) p.y = canvas.height;
        if (p.y > canvas.height) p.y = 0;
    });
    for (let i = 0; i < particles.length; i++) {
        for (let j = i + 1; j < particles.length; j++) {
            const dx = particles[i].x - particles[j].x;
            const dy = particles[i].y - particles[j].y;
            const dist = Math.sqrt(dx * dx + dy * dy);
            if (dist < 120) {
                ctx.beginPath();
                ctx.strokeStyle = `rgba(168, 85, 247, ${0.06 * (1 - dist / 120)})`;
                ctx.lineWidth = 0.5;
                ctx.moveTo(particles[i].x, particles[i].y);
                ctx.lineTo(particles[j].x, particles[j].y);
                ctx.stroke();
            }
        }
    }
    requestAnimationFrame(drawParticles);
}
drawParticles();

// ============ GENDER SELECTION ============
boyBtn.addEventListener('click', () => selectGender('boy'));
girlBtn.addEventListener('click', () => selectGender('girl'));

function selectGender(gender) {
    selectedGender = gender;
    boyBtn.classList.toggle('selected', gender === 'boy');
    girlBtn.classList.toggle('selected', gender === 'girl');
    nameWrap.style.display = 'block';
    enterBtn.style.display = 'block';
    visitorName.focus();
}

// ============ ENTER CELEBRATION ============
enterBtn.addEventListener('click', () => {
    if (!selectedGender) return;
    const name = visitorName.value.trim() || 'زائر';

    if (!isDemoMode) {
        localStorage.setItem(STORAGE_KEYS.prediction, selectedGender);
        localStorage.setItem(STORAGE_KEYS.visitor, name);

        fetch(`${API_BASE}/predictions.php?slug=${encodedSlug}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                name: name,
                gender: selectedGender,
                date: new Date().toLocaleString('ar-EG')
            })
        }).catch(e => console.log('Save prediction error:', e));
    }

    yourPredLabel.textContent = selectedGender === 'boy' ? '👦 ولد' : '👧 بنت';
    yourPredLabel.className = 'pred-badge ' + selectedGender;

    if (isDemoMode) {
        globalTargetDate = new Date(Date.now() + 5000);
        serverTimeOffset = 0;
        renderStats({ total: 24, boys: 11, girls: 13 });
        if (liveViewersBadge && liveViewersCount) {
            liveViewersCount.textContent = '24';
            liveViewersBadge.style.display = 'inline-flex';
        }
        setTimeout(() => spawnFloatingEmoji('❤️'), 700);
        setTimeout(() => spawnFloatingEmoji('✨'), 1500);
        setTimeout(() => spawnFloatingEmoji('🔥'), 2400);
    }

    goToPage('countdown');
    startCountdown();
    startUnifiedPolling();
    initTrivia();

    if (isMusicEnabled()) {
        if (suspenseMusic) suspenseMusic.volume = 0.2;
        if (heartbeatSnd) heartbeatSnd.volume = 0.4;
    } else {
        applyMusicPreference();
    }
});

// ============ LIVE REACTIONS ============
function sendReaction(emoji) {
    spawnFloatingEmoji(emoji);
    if (isDemoMode) return;

    fetch(`${API_BASE}/reactions.php?slug=${encodedSlug}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ emoji: emoji })
    }).catch(e => console.log('Reaction error:', e));
}

function spawnFloatingEmoji(emoji) {
    const el = document.createElement('div');
    el.className = 'floating-reaction';
    el.textContent = emoji;
    el.style.left = Math.random() * 80 + 10 + '%';
    document.body.appendChild(el);
    setTimeout(() => el.remove(), 4000);
}

// ============ PAGE NAVIGATION ============
function goToPage(name) {
    document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));
    const page = {
        welcome: welcomePage,
        countdown: countdownPage,
        suspense: suspensePage,
        reveal: revealPage
    }[name];
    if (page) page.classList.add('active');

    if (liveChatWrapper) {
        if (name === 'countdown' || name === 'reveal') {
            liveChatWrapper.classList.add('visible');
        } else {
            liveChatWrapper.classList.remove('visible');
        }
    }
}

// ============ LIVE CHAT LOGIC ============
if (chatToggleBtn && liveChatWrapper) {
    chatToggleBtn.addEventListener('click', () => {
        liveChatWrapper.classList.toggle('collapsed');
    });
}

let mySenderId = localStorage.getItem(STORAGE_KEYS.chatSender);
if (!mySenderId) {
    mySenderId = 'user_' + Math.random().toString(36).substr(2, 9);
    localStorage.setItem(STORAGE_KEYS.chatSender, mySenderId);
}

function addMessageToUI(msg) {
    if (!liveChatMessages) return;
    const msgDiv = document.createElement('div');
    msgDiv.className = 'chat-message';

    if (msg.sender_id === mySenderId) {
        msgDiv.classList.add('self');
    }

    const senderSpan = document.createElement('span');
    senderSpan.className = 'msg-sender';
    senderSpan.textContent = msg.name || 'زائر';

    const textSpan = document.createElement('span');
    textSpan.className = 'msg-text';
    textSpan.textContent = msg.text || '';

    msgDiv.appendChild(senderSpan);
    msgDiv.appendChild(textSpan);

    liveChatMessages.appendChild(msgDiv);
    liveChatMessages.scrollTop = liveChatMessages.scrollHeight;
}

function initLiveChat() {
    if (!liveChatMessages) return;

    function sendChatMessage() {
        const text = liveChatInput.value.trim();
        if (!text) return;

        const myName = (isDemoMode ? visitorName.value.trim() : localStorage.getItem(STORAGE_KEYS.visitor)) || 'زائر';

        if (isDemoMode) {
            addMessageToUI({ name: myName, text: text, sender_id: mySenderId });
            liveChatInput.value = '';
            return;
        }

        fetch(`${API_BASE}/chat.php?slug=${encodedSlug}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                name: myName,
                text: text,
                senderId: mySenderId
            })
        })
        .then(() => pollAll())
        .catch(e => console.log('Chat send error:', e));

        liveChatInput.value = '';
    }

    if (liveChatSendBtn && liveChatInput) {
        liveChatSendBtn.addEventListener('click', sendChatMessage);
        liveChatInput.addEventListener('keypress', (e) => {
            if (e.key === 'Enter') sendChatMessage();
        });
    }
}

initLiveChat();

// ============ COUNTDOWN ============
function startCountdown() {
    const target = globalTargetDate;

    function update() {
        const now = getSyncedNow();
        const diff = target.getTime() - now;

        if (diff <= 0) {
            clearInterval(countdownInterval);
            cdDays.textContent = '00';
            cdHours.textContent = '00';
            cdMinutes.textContent = '00';
            cdSeconds.textContent = '00';

            if (!isSuspenseStarted) {
                isSuspenseStarted = true;
                setTimeout(() => startSuspense(), 1000);
            }
            return;
        }

        const days = Math.floor(diff / 86400000);
        const hours = Math.floor((diff % 86400000) / 3600000);
        const minutes = Math.floor((diff % 3600000) / 60000);
        const seconds = Math.floor((diff % 60000) / 1000);

        cdDays.textContent = String(days).padStart(2, '0');
        cdHours.textContent = String(hours).padStart(2, '0');
        cdMinutes.textContent = String(minutes).padStart(2, '0');
        cdSeconds.textContent = String(seconds).padStart(2, '0');
    }

    update();
    countdownInterval = setInterval(update, 1000);
}

// ============ SUSPENSE ============
function wrapEmojis(text) {
    if (!text) return "";
    try {
        const regex = /(\p{Emoji_Presentation}|\p{Emoji}\uFE0F)/gu;
        return text.replace(regex, `<span class="emoji-fix">$1</span>`);
    } catch (e) {
        return text;
    }
}

async function fetchRevealPayloadIfNeeded() {
    if (isDemoMode) return true;
    if (eventData && eventData.revealed_gender && MAIN_BABY_NAME) {
        return true;
    }

    for (let attempt = 0; attempt < 5; attempt++) {
        try {
            const res = await fetch(`${API_BASE}/events.php?slug=${encodedSlug}`);
            const data = await res.json();
            if (data.success && data.is_revealed && data.revealed_gender) {
                eventData = { ...(eventData || {}), ...data };
                MAIN_BABY_NAME = (data.baby_name || '').trim();
                SUB_BABY_NAME = (data.sub_baby_name || '').trim();
                return true;
            }
        } catch (e) {
            console.log('Reveal fetch attempt error:', e);
        }
        await new Promise(r => setTimeout(r, 1000));
    }
    return false;
}

async function startSuspense() {
    const audioOn = isMusicEnabled();
    if (audioOn && !isAudioUnlocked) {
        audioOverlay.style.display = 'flex';
        await new Promise(resolve => {
            audioUnlockResolvers.push(resolve);
        });
    }

    goToPage('suspense');

    if (audioOn && suspenseMusic) {
        try {
            suspenseMusic.loop = true;
            suspenseMusic.volume = 0.5;
            suspenseMusic.play().catch(() => {});
        } catch (e) {
            console.log("Music play error in suspense:", e);
        }
    }

    document.body.style.animation = 'none';

    let introMessages = isDemoMode ? DEMO_INTRO_MESSAGES : DEFAULT_INTRO_MESSAGES;
    if (!isDemoMode && eventData && eventData.suspense_messages) {
        try {
            const parsed = JSON.parse(eventData.suspense_messages);
            if (Array.isArray(parsed) && parsed.length > 0) {
                introMessages = parsed.map(msg => ({
                    text: escapeHTML(msg.text),
                    delay: (msg.delay > 100) ? msg.delay : (msg.delay * 1000)
                }));
            }
        } catch (e) {
            console.log("Failed to parse custom suspense messages:", e);
        }
    }
    const finalMessages = [...introMessages, ...(isDemoMode ? DEMO_COUNTDOWN_MESSAGES : COUNTDOWN_MESSAGES)];

    for (let i = 0; i < finalMessages.length; i++) {
        const msg = finalMessages[i];
        suspenseText.innerHTML = wrapEmojis(msg.text);
        if (audioOn && heartbeatSnd) {
            heartbeatSnd.currentTime = 0;
            heartbeatSnd.play().catch(() => {});
        }

        if (i % 2 === 0) {
            suspenseText.classList.remove('blue-mode');
        } else {
            suspenseText.classList.add('blue-mode');
        }

        suspenseText.style.animation = 'none';
        void suspenseText.offsetWidth;

        if (msg.text.includes('huge-countdown')) {
            if (suspenseMusic) {
                try { suspenseMusic.pause(); } catch (e) {}
            }
            const n = msg.text.replace(/[^0-9]/g, '');
            if (audioOn && (n === "10" || (isDemoMode && n === "3")) && countdownSnd) {
                countdownSnd.play().catch(() => {});
            }
            suspenseText.style.animation = 'popTextNumber 1s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards';
            document.body.style.animation = 'shake 0.3s ease';
            setTimeout(() => { document.body.style.animation = ''; }, 300);
        } else {
            const animSec = (msg.delay / 1000).toFixed(1);
            suspenseText.style.animation = `popTextSentence ${animSec}s ease-in-out forwards`;
        }

        await new Promise(r => setTimeout(r, msg.delay));
    }

    if (suspenseMusic) suspenseMusic.pause();
    if (heartbeatSnd) heartbeatSnd.pause();

    await fetchRevealPayloadIfNeeded();
    startReveal();
}

const shakeStyle = document.createElement('style');
shakeStyle.textContent = `
    @keyframes shake {
        0%,100% { transform: translateX(0); }
        25% { transform: translateX(-5px); }
        75% { transform: translateX(5px); }
    }
`;
document.head.appendChild(shakeStyle);

// ============ GRAND REVEAL ============
function finalizeRevealPresentation() {
    if (balloonContainer) balloonContainer.style.display = 'none';
    if (revealContent) revealContent.style.display = 'block';

    if (isMusicEnabled()) {
        if (popSnd) popSnd.play().catch(() => {});
        if (cheerSnd) cheerSnd.play().catch(() => {});
    }

    revealName.innerHTML = '';
    const mainDiv = document.createElement('div');
    mainDiv.className = 'main-name-reveal';
    mainDiv.textContent = MAIN_BABY_NAME;

    const subDiv = document.createElement('div');
    subDiv.className = 'sub-name-reveal';
    subDiv.textContent = SUB_BABY_NAME;

    revealName.appendChild(mainDiv);
    revealName.appendChild(subDiv);
    revealName.style.opacity = '1';

    launchConfetti();
    showVisitorPredictions();
}

function startReveal() {
    applyGenderStyles();
    goToPage('reveal');

    if (MAIN_BABY_NAME) {
        document.title = `🎀 احتفالية الكشف | ${MAIN_BABY_NAME}`;
    }

    const revealMode = (eventData && eventData.reveal_mode) ? eventData.reveal_mode : 'auto';
    if (revealMode === 'balloon' && balloonContainer && balloon) {
        revealContent.style.display = 'none';
        balloonContainer.style.display = 'flex';
        balloon.classList.remove('popping');

        const onBalloonClick = () => {
            balloon.classList.add('popping');
            if (popSnd) {
                popSnd.currentTime = 0;
                popSnd.play().catch(() => {});
            }
            setTimeout(() => {
                finalizeRevealPresentation();
            }, 340);
        };
        balloon.addEventListener('click', onBalloonClick, { once: true });
        return;
    }

    finalizeRevealPresentation();
}

// ============ SHARE CARD ============
async function downloadCard() {
    if (!isDemoMode && eventData && eventData.has_custom_card) {
        if (!cachedCustomCardImage) {
            try {
                const res = await fetch(`${API_BASE}/events.php?slug=${encodedSlug}&include_card=1`);
                const data = await res.json();
                if (data.success && data.custom_card_image) {
                    cachedCustomCardImage = data.custom_card_image;
                }
            } catch (e) {
                console.error('Failed to fetch custom card image:', e);
            }
        }
        if (cachedCustomCardImage && cachedCustomCardImage.trim() !== '') {
            const link = document.createElement('a');
            link.download = `baby-reveal-${MAIN_BABY_NAME || 'memory'}.png`;
            link.href = cachedCustomCardImage;
            link.click();
            return;
        }
    }

    const area = document.getElementById('souvenirCard');
    const btn = document.querySelector('.share-btn');

    if (btn) btn.style.display = 'none';

    const d = new Date();
    document.getElementById('cardDate').textContent = `${d.getFullYear()}/${d.getMonth() + 1}/${d.getDate()}`;

    html2canvas(area, {
        backgroundColor: null,
        scale: 3,
        useCORS: true,
        allowTaint: true,
        letterRendering: false
    }).then(canvas => {
        const link = document.createElement('a');
        link.download = `baby-reveal-${MAIN_BABY_NAME || 'memory'}.png`;
        link.href = canvas.toDataURL('image/png');
        link.click();
        if (btn) btn.style.display = 'block';
    }).catch(err => {
        console.error("Capture Error:", err);
        if (btn) btn.style.display = 'block';
    });
}

// ============ VISITOR PREDICTIONS & WINNERS DRAW ============
function doesPredictionMatchGender(predGender, actualGender) {
    if (actualGender === 'twins_mixed') return true;
    if (actualGender === 'boy' || actualGender === 'twins_boys') return predGender === 'boy';
    if (actualGender === 'girl' || actualGender === 'twins_girls') return predGender === 'girl';
    return predGender === actualGender;
}

function renderWinnersBox(entries) {
    const winnersBox = document.getElementById('winnersBox');
    const winnersCount = document.getElementById('winnersCount');
    const winnersList = document.getElementById('winnersList');
    const drawBtn = document.getElementById('drawWinnerBtn');
    const drawnDisplay = document.getElementById('drawnWinnerDisplay');

    if (!winnersBox || !winnersList || !winnersCount || !drawBtn || !drawnDisplay) return;
    if (!eventData || !eventData.revealed_gender) return;

    const winners = entries.filter(e => doesPredictionMatchGender(e.gender, eventData.revealed_gender));
    winnersCount.textContent = String(winners.length);

    if (winners.length === 0) {
        winnersBox.style.display = 'none';
        return;
    }

    winnersList.innerHTML = '';
    const pillEls = winners.map(w => {
        const pill = document.createElement('span');
        pill.className = 'winner-pill';
        pill.textContent = (w.gender === 'boy' ? '👦 ' : '👧 ') + (w.name || 'زائر');
        winnersList.appendChild(pill);
        return { pill, data: w };
    });

    winnersBox.style.display = 'block';

    drawBtn.onclick = () => {
        if (pillEls.length === 0) return;
        drawBtn.disabled = true;
        drawBtn.textContent = '🎲 جاري السحب...';
        pillEls.forEach(p => {
            p.pill.classList.remove('highlighted', 'winner-final', 'dimmed');
        });

        drawnDisplay.className = 'drawn-winner-banner rolling';
        drawnDisplay.style.display = 'block';
        drawnDisplay.textContent = '✨ جاري تدوير عجلة الحظ...';

        let ticks = 0;
        let lastIdx = -1;
        const maxTicks = 20;

        function runTick() {
            pillEls.forEach(p => p.pill.classList.remove('highlighted'));

            let randIdx = Math.floor(Math.random() * pillEls.length);
            if (pillEls.length > 1 && randIdx === lastIdx) {
                randIdx = (randIdx + 1) % pillEls.length;
            }
            lastIdx = randIdx;

            const current = pillEls[randIdx];
            current.pill.classList.add('highlighted');
            drawnDisplay.textContent = `🎲 ${current.data.name || 'زائر'}...`;
            ticks++;

            if (ticks < maxTicks) {
                const delay = ticks < 8 ? 70 : (ticks < 14 ? 120 : (ticks < 18 ? 200 : 310));
                setTimeout(runTick, delay);
                return;
            }

            pillEls.forEach((p, idx) => {
                if (idx !== randIdx) p.pill.classList.add('dimmed');
            });
            current.pill.classList.add('winner-final');
            if (typeof current.pill.scrollIntoView === 'function') {
                current.pill.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }

            drawnDisplay.className = 'drawn-winner-banner revealed';
            drawnDisplay.innerHTML = '';

            const labelDiv = document.createElement('div');
            labelDiv.className = 'drawn-winner-label';
            labelDiv.textContent = '👑 الفائز المحظوظ بالقرعة 🎁';

            const nameDiv = document.createElement('div');
            nameDiv.className = 'drawn-winner-name';
            nameDiv.textContent = current.data.name || 'زائر';

            const subDiv = document.createElement('div');
            subDiv.className = 'drawn-winner-sub';
            subDiv.textContent = 'مبرووووك! توقعك كان في محله 🎉';

            drawnDisplay.appendChild(labelDiv);
            drawnDisplay.appendChild(nameDiv);
            drawnDisplay.appendChild(subDiv);

            drawBtn.textContent = '🔄 سحب فائز آخر';
            drawBtn.disabled = false;

            if (isMusicEnabled() && cheerSnd) {
                cheerSnd.currentTime = 0;
                cheerSnd.play().catch(() => {});
            }
            launchConfetti();
        }

        runTick();
    };
}

async function showVisitorPredictions() {
    const existingWall = revealPage.querySelector('.predictions-wall');
    if (existingWall) existingWall.remove();

    const container = document.createElement('div');
    container.className = 'predictions-wall';
    revealPage.appendChild(container);

    let entries = [];
    if (isDemoMode) {
        const userName = (visitorName && visitorName.value.trim()) || 'أنت';
        entries = [
            { name: userName, gender: selectedGender || 'girl', timestamp: Date.now() },
            { name: 'خالة سارة', gender: 'girl', timestamp: Date.now() - 10000 },
            { name: 'أم محمد', gender: 'girl', timestamp: Date.now() - 20000 },
            { name: 'عمو خالد', gender: 'boy', timestamp: Date.now() - 30000 },
            { name: 'نورة', gender: 'girl', timestamp: Date.now() - 40000 },
            { name: 'أحمد', gender: 'boy', timestamp: Date.now() - 50000 }
        ];
    } else {
        try {
            const res = await fetch(`${API_BASE}/predictions.php?slug=${encodedSlug}`);
            entries = await res.json();
        } catch (e) {
            console.log('Failed to load predictions:', e);
            return;
        }
    }

    if (!Array.isArray(entries) || entries.length === 0) return;

    entries.sort((a, b) => (parseInt(b.timestamp) || 0) - (parseInt(a.timestamp) || 0));

    entries.forEach((pred, index) => {
        setTimeout(() => {
            const bubble = document.createElement('div');
            const isBoy = pred.gender === 'boy';
            bubble.className = `pred-bubble ${isBoy ? 'boy' : 'girl'}`;

            const scale = Math.random() * 0.3 + 0.85;
            bubble.style.transform = `scale(${scale})`;

            bubble.innerHTML = `
                <div class="bubble-icon">${isBoy ? '👦' : '👧'}</div>
                <div class="bubble-content">
                    <span class="bubble-name">${escapeHTML(pred.name)}</span>
                    <span class="bubble-text">توقع ${isBoy ? 'ولد' : 'بنت'}</span>
                </div>
            `;

            const x = Math.random() * 85 + 5;
            bubble.style.left = `${x}%`;
            bubble.style.animationDuration = `${Math.random() * 5 + 12}s`;
            bubble.style.animationDelay = `${Math.random() * 2}s`;

            container.appendChild(bubble);
        }, index * 400);
    });

    renderWinnersBox(entries);
}

// ============ CONFETTI ============
function launchConfetti() {
    const confettiCanvas = document.getElementById('confettiCanvas');
    const cCtx = confettiCanvas.getContext('2d');
    confettiCanvas.width = window.innerWidth;
    confettiCanvas.height = window.innerHeight;

    const pieces = [];
    const gender = eventData ? eventData.revealed_gender : 'girl';
    let colors = ['#ff6b9d', '#ffa2c4', '#f9a8d4', '#c4b5fd', '#a855f7', '#f6d365', '#ff85a1', '#fbc2eb', '#fff'];
    if (gender === 'boy' || gender === 'twins_boys') {
        colors = ['#38bdf8', '#60a5fa', '#93c5fd', '#fcd34d', '#fbbf24', '#ffffff', '#0284c7'];
    } else if (gender === 'twins_mixed') {
        colors = ['#38bdf8', '#f472b6', '#fcd34d', '#a855f7', '#ffffff', '#60a5fa', '#ff85a1'];
    }

    function addBurst() {
        for (let i = 0; i < 80; i++) {
            pieces.push({
                x: Math.random() * confettiCanvas.width,
                y: -20,
                w: Math.random() * 10 + 5,
                h: Math.random() * 6 + 3,
                color: colors[Math.floor(Math.random() * colors.length)],
                speedX: (Math.random() - 0.5) * 6,
                speedY: Math.random() * 4 + 2,
                rotation: Math.random() * 360,
                rotSpeed: (Math.random() - 0.5) * 10,
                opacity: 1
            });
        }
    }

    addBurst();
    setTimeout(addBurst, 1000);
    setTimeout(addBurst, 2500);
    setTimeout(addBurst, 4000);

    function animateConfetti() {
        cCtx.clearRect(0, 0, confettiCanvas.width, confettiCanvas.height);

        for (let i = pieces.length - 1; i >= 0; i--) {
            const p = pieces[i];
            cCtx.save();
            cCtx.translate(p.x, p.y);
            cCtx.rotate((p.rotation * Math.PI) / 180);
            cCtx.globalAlpha = p.opacity;
            cCtx.fillStyle = p.color;
            cCtx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
            cCtx.restore();

            p.x += p.speedX;
            p.y += p.speedY;
            p.speedY += 0.05;
            p.rotation += p.rotSpeed;
            p.opacity -= 0.003;

            if (p.y > confettiCanvas.height + 20 || p.opacity <= 0) {
                pieces.splice(i, 1);
            }
        }

        if (pieces.length > 0) {
            requestAnimationFrame(animateConfetti);
        }
    }

    animateConfetti();

    let burstCount = 0;
    const burstInterval = setInterval(() => {
        addBurst();
        burstCount++;
        if (burstCount > 10) clearInterval(burstInterval);
    }, 3000);
}

// ============ ADMIN PANEL (HOST ONLY) ============
document.addEventListener('keydown', (e) => {
    if (!isDemoMode && e.ctrlKey && e.shiftKey && e.key === 'A') {
        e.preventDefault();
        openAdmin();
    }
});

let tapCount = 0;
let tapTimer = null;
document.addEventListener('click', (e) => {
    if (!isDemoMode && e.clientX < 60 && e.clientY < 60) {
        tapCount++;
        clearTimeout(tapTimer);
        tapTimer = setTimeout(() => { tapCount = 0; }, 800);
        if (tapCount >= 3) {
            tapCount = 0;
            openAdmin();
        }
    }
});

async function openAdmin() {
    if (!adminPanel || isDemoMode) return;
    adminPanel.style.display = 'flex';
    try {
        const res = await fetch(`${API_BASE}/settings.php?key=targetDate&slug=${encodedSlug}`);
        const data = await res.json();
        if (data.value) {
            targetDateInput.value = data.value.replace(' ', 'T').slice(0, 16);
        }
    } catch (e) {
        console.log('Failed to load admin settings:', e);
    }
}

if (saveTargetBtn) {
    saveTargetBtn.addEventListener('click', async () => {
        const val = targetDateInput.value;
        if (!val) return;
        try {
            const dateVal = val.replace('T', ' ') + ':00';
            const res = await fetch(`${API_BASE}/settings.php`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ key: 'targetDate', value: dateVal, slug: eventSlug })
            });
            const result = await res.json();
            if (res.status === 401 || res.status === 403) {
                alert('⚠️ هذه الميزة متاحة لمنظم الحدث المسجل دخوله فقط. يرجى تسجيل الدخول من لوحة التحكم (dashboard.html).');
                return;
            }
            if (result.success) {
                adminPanel.style.display = 'none';
                alert('✅ تم حفظ الموعد ونشره لجميع الزوار بنجاح!');
                pollAll();
            } else {
                alert(result.error || 'حدث خطأ أثناء الحفظ');
            }
        } catch (err) {
            alert('حدث خطأ أثناء الحفظ');
            console.error(err);
        }
    });
}

if (closeAdminBtn) {
    closeAdminBtn.addEventListener('click', () => {
        adminPanel.style.display = 'none';
    });
}

// ============ INITIALIZE ============
document.addEventListener('DOMContentLoaded', () => {
    if (isDemoMode) {
        initDemoMode();
    } else {
        loadEvent();
    }
});

function initDemoMode() {
    if (demoBanner) demoBanner.style.display = 'inline-flex';
    document.title = '🎬 معاينة حية | احتفالية الكشف عن المولود';
    eventData = {
        baby_name: 'إيلان',
        sub_baby_name: 'عائلة السعيد',
        revealed_gender: 'girl',
        card_theme: 'girl_garden',
        reveal_mode: 'balloon',
        music_enabled: true,
        trivia_questions: [
            { question: 'من أول من عرف بخبر الحمل السعيد؟ 🤫', options: ['الأم فقط', 'الأب مباشرة', 'الجدة الغالية'], correct: 1 },
            { question: 'ما أكثر شيء اشتهته الأم خلال فترة الحمل؟ 🍓', options: ['الحلويات والشوكولاتة', 'الموالح والحوامض', 'الفواكه الطازجة'], correct: 1 },
            { question: 'من تتوقعون أن يكون الأكثر سعادة عند الكشف؟ 🥰', options: ['الأم', 'الأب', 'الجد والجدة'], correct: 2 }
        ],
        is_revealed: false,
        has_custom_card: false
    };
    MAIN_BABY_NAME = eventData.baby_name;
    SUB_BABY_NAME = eventData.sub_baby_name;

    addMessageToUI({ name: 'خالة سارة', text: 'يا رب تطلع بنوتة قمر 🌸', sender_id: 'demo1' });
    addMessageToUI({ name: 'عمو خالد', text: 'أنا متأكد إنه ولد بإذن الله 👦💙', sender_id: 'demo2' });
    addMessageToUI({ name: 'أم محمد', text: 'متحمسين جداً للحظة الكشف!! 😍✨', sender_id: 'demo3' });

    goToPage('welcome');
}

async function loadEvent() {
    if (!encodedSlug) return;
    try {
        const res = await fetch(`${API_BASE}/events.php?slug=${encodedSlug}`);
        const data = await res.json();

        if (!data.success) {
            if (data.status === 'expired') {
                showExpiredOverlay();
            } else {
                alert('الاحتفالية غير موجودة!');
                window.location.href = 'landing.html';
            }
            return;
        }

        eventData = data;
        applyMusicPreference();

        if (typeof data.server_time_ms === 'number') {
            serverTimeOffset = data.server_time_ms - Date.now();
        }
        currentTargetDateRaw = data.target_date;
        globalTargetDate = parseTargetDate(data.target_date, data.target_date_iso);

        document.title = '🎀 احتفالية الكشف عن المولود';

        if (data.is_revealed) {
            MAIN_BABY_NAME = (data.baby_name || '').trim();
            SUB_BABY_NAME = (data.sub_baby_name || '').trim();
            applyGenderStyles();
        }

        if (data.keepsake_mode && data.is_revealed) {
            applyKeepsakeMode(true);
            pollAll();
            startReveal();
            return;
        }

        startPresenceTracking();

        const existingPrediction = localStorage.getItem(STORAGE_KEYS.prediction);
        if (existingPrediction) {
            selectedGender = existingPrediction;
            yourPredLabel.textContent = selectedGender === 'boy' ? '👦 ولد' : '👧 بنت';
            yourPredLabel.className = 'pred-badge ' + selectedGender;
            goToPage('countdown');
            startCountdown();
            startUnifiedPolling();
            initTrivia();
        } else {
            goToPage('welcome');
        }
    } catch (e) {
        console.error(e);
        alert('فشل تحميل بيانات الاحتفالية من الخادم');
    }
}

let isExpiredShown = false;
function showExpiredOverlay() {
    if (isExpiredShown) return;
    isExpiredShown = true;
    const overlay = document.createElement('div');
    overlay.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(255,255,255,0.96);backdrop-filter:blur(10px);z-index:99999;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:20px;text-align:center;font-family:"Tajawal",sans-serif;direction:rtl;';
    overlay.innerHTML = `
        <div style="font-size:5rem;margin-bottom:20px;animation:bounce 2s infinite;">⏳</div>
        <h1 style="color:#7c3aed;font-size:2rem;font-weight:900;margin-bottom:12px;">انتهت الفترة التجريبية للاحتفالية</h1>
        <p style="color:#6b7280;font-size:1.1rem;max-width:500px;margin-bottom:30px;line-height:1.6;">عذراً، انتهت الفترة التجريبية الخاصة بهذه الصفحة. يرجى من منظم الاحتفالية الدخول للوحة التحكم وتفعيل الاشتراك لمدة 5 أيام لإتاحتها للزوار.</p>
        <a href="landing.html" style="background:linear-gradient(135deg,#7c3aed,#a855f7);color:white;text-decoration:none;padding:14px 35px;border-radius:50px;font-weight:800;font-size:1.1rem;box-shadow:0 8px 24px rgba(124,58,237,0.3);">الذهاب للموقع الرئيسي</a>
    `;
    document.body.appendChild(overlay);
}

// ============ PREMIUM SOUVENIR CARD FRAMES (SVG) ============
const GIRL_RIBBON_SVG = `
<svg width="600" height="800" viewBox="0 0 600 800" xmlns="http://www.w3.org/2000/svg" style="position: absolute; top:0; left:0; width:100%; height:100%; pointer-events: none;">
  <defs>
    <linearGradient id="ribbonGradGirl" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#e39ca9" />
      <stop offset="100%" stop-color="#c65b71" />
    </linearGradient>
  </defs>
  <path d="M 120,590 L 175,590 L 175,634 L 120,634 L 135,612 Z" fill="#e39ca9" stroke="#ffffff" stroke-width="2" stroke-linejoin="round" />
  <path d="M 425,590 L 480,590 L 465,612 L 480,634 L 425,634 Z" fill="#e39ca9" stroke="#ffffff" stroke-width="2" stroke-linejoin="round" />
  <path d="M 175,634 L 175,644 L 165,634 Z" fill="#8c3647" />
  <path d="M 425,634 L 425,644 L 435,634 Z" fill="#8c3647" />
  <rect x="160" y="580" width="280" height="54" rx="4" fill="url(#ribbonGradGirl)" stroke="#ffffff" stroke-width="2" />
</svg>
`;

const BOY_RIBBON_SVG = `
<svg width="600" height="800" viewBox="0 0 600 800" xmlns="http://www.w3.org/2000/svg" style="position: absolute; top:0; left:0; width:100%; height:100%; pointer-events: none;">
  <defs>
    <linearGradient id="ribbonGradBoy" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#ebd287" />
      <stop offset="100%" stop-color="#d4af37" />
    </linearGradient>
  </defs>
  <path d="M 120,590 L 175,590 L 175,634 L 120,634 L 135,612 Z" fill="#ebd287" stroke="#ffffff" stroke-width="2" stroke-linejoin="round" />
  <path d="M 425,590 L 480,590 L 465,612 L 480,634 L 425,634 Z" fill="#ebd287" stroke="#ffffff" stroke-width="2" stroke-linejoin="round" />
  <path d="M 175,634 L 175,644 L 165,634 Z" fill="#8c6d1a" />
  <path d="M 425,634 L 425,644 L 435,634 Z" fill="#8c6d1a" />
  <rect x="160" y="580" width="280" height="54" rx="4" fill="url(#ribbonGradBoy)" stroke="#ffffff" stroke-width="2" />
</svg>
`;

function getDecoratedName(name) {
    if (!name) return "";
    return name.trim();
}

const GENDER_CONFIG = {
    boy: {
        icon: '👦⭐',
        title: 'إنه ولد!',
        decorations: '<span>⭐</span><span>🧸</span><span>🚀</span><span>👑</span><span>💎</span>',
        message: 'اللهم بارك لنا فيه وأنبته نباتاً حسناً 🤲',
        flowers: '💙🌟⭐👑🧸👑⭐🌟💙',
        cardTag: 'إِنَّهُ وَلَدٌ!',
        cardPrayer: 'اللَّهُمَّ أَنْبَتَهُ نَبَاتًا حَسَنًا',
        pageTheme: 'boy',
        defaultCardTheme: 'boy_balloon'
    },
    girl: {
        icon: '👸🎀',
        title: 'إنها بنت!',
        decorations: '<span>🌸</span><span>🎀</span><span>💖</span><span>🦋</span><span>🌷</span>',
        message: 'اللهم بارك لنا فيها وأنبتها نباتاً حسناً 🤲',
        flowers: '🌺🌸🌷💐🌹🌺🌸🌷',
        cardTag: 'إِنَّهَا بِنْتُ!',
        cardPrayer: 'اللَّهُمَّ أَنْبَتَهَا نَبَاتًا حَسَنًا',
        pageTheme: 'girl',
        defaultCardTheme: 'girl_garden'
    },
    twins_boys: {
        icon: '👦👦👑',
        title: 'توأم أولاد!',
        decorations: '<span>⭐</span><span>👑</span><span>🚀</span><span>🧸</span><span>💎</span>',
        message: 'اللهم بارك لنا فيهما وأنبتهما نباتاً حسناً 🤲',
        flowers: '💙👑🌟👦👦🌟👑💙',
        cardTag: 'تَوْأَمُ أَوْلَادٍ!',
        cardPrayer: 'اللَّهُمَّ أَنْبِتْهُمَا نَبَاتًا حَسَنًا',
        pageTheme: 'boy',
        defaultCardTheme: 'boy_royal'
    },
    twins_girls: {
        icon: '👧👧🎀',
        title: 'توأم بنات!',
        decorations: '<span>🌸</span><span>🎀</span><span>💖</span><span>🦋</span><span>🌷</span>',
        message: 'اللهم بارك لنا فيهما وأنبتهما نباتاً حسناً 🤲',
        flowers: '🌺🌸👧👧🎀🌷🌹🌺',
        cardTag: 'تَوْأَمُ بَنَاتٍ!',
        cardPrayer: 'اللَّهُمَّ أَنْبِتْهُمَا نَبَاتًا حَسَنًا',
        pageTheme: 'girl',
        defaultCardTheme: 'girl_boho'
    },
    twins_mixed: {
        icon: '👦👧✨',
        title: 'توأم ولد وبنت!',
        decorations: '<span>💙</span><span>💖</span><span>👑</span><span>🎀</span><span>✨</span>',
        message: 'اللهم بارك لنا فيهما وأنبتهما نباتاً حسناً 🤲',
        flowers: '💙🌸👦👧🌟🎀🌺💙',
        cardTag: 'تَوْأَمُ وَلَدٍ وَبِنْتٍ!',
        cardPrayer: 'اللَّهُمَّ أَنْبِتْهُمَا نَبَاتًا حَسَنًا',
        pageTheme: 'mixed',
        defaultCardTheme: 'girl_boho'
    }
};

const CARD_THEMES = {
    girl_garden: {
        bg: "url('girl_garden.webp')",
        ribbon: 'girl',
        tagColor: '#ffffff',
        prayerColor: '#5a7a52',
        nameColor: '#c75b7a',
        nameShadow: '0 4px 10px rgba(199, 91, 122, 0.18)',
        subColor: '#5a7a52',
        dateColor: '#8da883'
    },
    girl_boho: {
        bg: "url('girl_boho.webp')",
        ribbon: 'girl',
        tagColor: '#ffffff',
        prayerColor: '#7c5362',
        nameColor: '#a23b5e',
        nameShadow: '0 4px 10px rgba(162, 59, 94, 0.18)',
        subColor: '#7c5362',
        dateColor: '#9c7886'
    },
    boy_balloon: {
        bg: "url('boy_balloon.webp')",
        ribbon: 'boy',
        tagColor: '#0c1d3b',
        prayerColor: '#4a607a',
        nameColor: '#1f487e',
        nameShadow: '0 3px 10px rgba(255, 255, 255, 0.7)',
        subColor: '#4a607a',
        dateColor: '#6f88a5'
    },
    boy_royal: {
        bg: "url('boy_royal.webp')",
        ribbon: 'boy',
        tagColor: '#0c1d3b',
        prayerColor: '#3f5175',
        nameColor: '#162d59',
        nameShadow: '0 3px 10px rgba(255, 255, 255, 0.7)',
        subColor: '#3f5175',
        dateColor: '#5b6e94'
    }
};

let lastAppliedStyleKey = null;
function applyGenderStyles() {
    if (!eventData || !eventData.revealed_gender) return;

    const cardName = document.getElementById('cardName');
    const cardSubText = document.getElementById('cardSubText');
    if (cardName) cardName.textContent = getDecoratedName(MAIN_BABY_NAME);
    if (cardSubText) cardSubText.textContent = getDecoratedName(SUB_BABY_NAME);

    const genderKey = GENDER_CONFIG[eventData.revealed_gender] ? eventData.revealed_gender : 'girl';
    const rawTheme = eventData.card_theme || 'auto';
    const styleKey = `${genderKey}|${rawTheme}`;
    if (lastAppliedStyleKey === styleKey) return;
    lastAppliedStyleKey = styleKey;

    const cfg = GENDER_CONFIG[genderKey];
    const resolvedThemeKey = (rawTheme !== 'auto' && CARD_THEMES[rawTheme]) ? rawTheme : cfg.defaultCardTheme;
    const theme = CARD_THEMES[resolvedThemeKey];

    const revealIcon = document.querySelector('.reveal-icon');
    const revealTitle = document.querySelector('.reveal-title');
    const revealDecorations = document.querySelector('.reveal-decorations');
    const revealMessage = document.querySelector('.reveal-message');
    const revealFlowers = document.querySelector('.reveal-flowers');

    if (revealIcon) revealIcon.textContent = cfg.icon;
    if (revealTitle) revealTitle.textContent = cfg.title;
    if (revealDecorations) revealDecorations.innerHTML = cfg.decorations;
    if (revealMessage) revealMessage.textContent = cfg.message;
    if (revealFlowers) revealFlowers.textContent = cfg.flowers;

    if (revealPage) {
        revealPage.classList.remove('boy-theme', 'twins-mixed-theme');
        if (cfg.pageTheme === 'boy') {
            revealPage.classList.add('boy-theme');
            revealPage.style.background = '';
        } else if (cfg.pageTheme === 'mixed') {
            revealPage.classList.add('twins-mixed-theme');
            revealPage.style.background = '';
        } else {
            revealPage.style.background = 'linear-gradient(135deg, #1a0a2e, #2d1b4e, #1a0a2e)';
        }
    }

    const souvenirCard = document.getElementById('souvenirCard');
    const cardSvgContainer = document.getElementById('cardSvgContainer');
    const cardGenderTag = document.getElementById('cardGenderTag');
    const cardPrayer = document.getElementById('cardPrayer');
    const cardDate = document.getElementById('cardDate');

    if (souvenirCard) {
        souvenirCard.style.backgroundImage = theme.bg;
        souvenirCard.style.backgroundSize = '100% 100%';
    }
    if (cardSvgContainer) {
        cardSvgContainer.innerHTML = theme.ribbon === 'boy' ? BOY_RIBBON_SVG : GIRL_RIBBON_SVG;
    }
    if (cardGenderTag) {
        cardGenderTag.textContent = cfg.cardTag;
        cardGenderTag.style.color = theme.tagColor;
    }
    if (cardPrayer) {
        cardPrayer.textContent = cfg.cardPrayer;
        cardPrayer.style.color = theme.prayerColor;
        cardPrayer.style.textShadow = 'none';
    }
    if (cardName) {
        cardName.style.color = theme.nameColor;
        cardName.style.textShadow = theme.nameShadow;
    }
    if (cardSubText) {
        cardSubText.style.color = theme.subColor;
        cardSubText.style.textShadow = 'none';
    }
    if (cardDate) {
        cardDate.style.color = theme.dateColor;
        cardDate.style.textShadow = 'none';
    }
}

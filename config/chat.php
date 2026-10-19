<?php

return [
    'history_limit' => (int) env('CHAT_HISTORY_LIMIT', 50),
    'history_ttl_minutes' => (int) env('CHAT_HISTORY_TTL_MINUTES', 30),
    'dom_message_limit' => (int) env('CHAT_DOM_MESSAGE_LIMIT', 300),
    'heartbeat_seconds' => (int) env('CHAT_HEARTBEAT_SECONDS', 180),
    'guest_stale_hours' => (int) env('CHAT_GUEST_STALE_HOURS', 24),

    // Primary limits are per temporary identity/session. Network limits are deliberately
    // higher so users behind NAT / CGNAT do not exhaust each other's quota.
    'message_user_attempts' => (int) env('CHAT_MESSAGE_USER_ATTEMPTS', 8),
    'message_network_attempts' => (int) env('CHAT_MESSAGE_NETWORK_ATTEMPTS', 100),
    'message_decay_seconds' => (int) env('CHAT_MESSAGE_DECAY_SECONDS', 10),
    'register_session_attempts' => (int) env('CHAT_REGISTER_SESSION_ATTEMPTS', 3),
    'register_network_attempts' => (int) env('CHAT_REGISTER_NETWORK_ATTEMPTS', 30),
    'register_decay_seconds' => (int) env('CHAT_REGISTER_DECAY_SECONDS', 600),
];

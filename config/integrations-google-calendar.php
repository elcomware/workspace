<?php

return [
    'enabled' => env('WORKSPACE_GOOGLE_CALENDAR_ENABLED', false),
    'event_namespace' => env('WORKSPACE_GOOGLE_CALENDAR_EVENT_NAMESPACE'),
    'client_id' => env('WORKSPACE_GOOGLE_CALENDAR_CLIENT_ID'),
    'client_secret' => env('WORKSPACE_GOOGLE_CALENDAR_CLIENT_SECRET'),
    'redirect_uri' => env('WORKSPACE_GOOGLE_CALENDAR_REDIRECT_URI'),
];

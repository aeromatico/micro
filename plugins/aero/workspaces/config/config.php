<?php

return [
    // Secreto compartido con el ejecutor de agentes (deploy/agent-runner). Vacío = API apagada.
    'runner_token' => env('AERO_RUNNER_TOKEN'),
];

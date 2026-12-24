<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use Core\Controller as Controller;

/**
 * GET /health - Kubernetes liveness/readiness probe target (see Dockerfile's
 * HEALTHCHECK and the Helm chart's probe config). Deliberately does a real,
 * cheap DB round-trip (not just "PHP is up") - a pod that can't reach Postgres
 * should fail its readiness check and stop receiving traffic, not report healthy.
 */
class HealthController extends Controller
{
    public function index(): void
    {
        try {
            // Bypasses the pool and the query cache: a cached SELECT would keep
            // reporting healthy after the database went away. Short timeout so a
            // hung database fails the probe instead of stalling it.
            $config = (new \Config\Database())->getConnectionConfig();
            $pdo = new \PDO(
                "pgsql:host={$config['host']};port={$config['port']};dbname={$config['database']}",
                $config['username'],
                $config['password'],
                [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_TIMEOUT => 2]
            );
            $pdo->query('SELECT 1')->fetchColumn();

            $this->json(['ok' => true]);
        } catch (\Throwable) {
            $this->json(['ok' => false], 503);
        }
    }
}

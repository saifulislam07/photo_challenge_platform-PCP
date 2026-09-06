import { check } from 'k6';
import http from 'k6/http';
import { BASE_URL } from './lib/session.js';

/**
 * Concurrent reads of the most-read page.
 *
 * This is really a test of the cache, and of what happens the moment it is
 * invalidated — which is every time anybody uploads. A uniform response time
 * means the cache is working; a bimodal split means every invalidation is
 * stampeding, and the p99 threshold below is what catches that.
 */
export const options = {
    scenarios: {
        steady: {
            executor: 'constant-arrival-rate',
            rate: 200,
            timeUnit: '1s',
            duration: '5m',
            preAllocatedVUs: 100,
            maxVUs: 500,
        },
    },
    thresholds: {
        // Half a second, because this is a cached read. Slower means the cache
        // is not doing its job.
        http_req_duration: ['p(95)<500'],
        http_req_failed: ['rate<0.005'],

        // The tail matters more than the median here: a p99 far above the p95
        // is the signature of a stampede after invalidation.
        'http_req_duration{expected_response:true}': ['p(99)<1500'],
    },
};

export default function () {
    // Paged rather than page one only: page one is the page a naive cache
    // warms, and the deeper pages are where an uncached query would show.
    const page = Math.ceil(Math.random() * 5);

    const res = http.get(`${BASE_URL}/api/v1/leaderboard?page=${page}`, {
        headers: { Accept: 'application/json' },
    });

    check(res, {
        ok: (r) => r.status === 200,
        'has rows': (r) => Array.isArray(r.json('data')),
    });
}

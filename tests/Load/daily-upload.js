import { check, sleep } from 'k6';
import http from 'k6/http';
import { Trend } from 'k6/metrics';
import { BASE_URL, authHeaders, fakePhoto, login } from './lib/session.js';

/**
 * The evening rush.
 *
 * The window shuts at midnight and the reminder goes at 20:00, so a large share
 * of the day's uploads arrive in one band. This models that shape rather than a
 * flat rate: constant load never finds the problem here, because the problem is
 * the queue depth that builds during the peak.
 *
 * What it is really testing is whether the `media` queue drains faster than it
 * fills. **Watch Horizon's queue depth, not only the response times** — a fast
 * response with an unbounded queue behind it is exactly the failure this exists
 * to find, and it looks like a pass from k6 alone.
 */

const uploadDuration = new Trend('upload_duration', true);

export const options = {
    scenarios: {
        evening_rush: {
            executor: 'ramping-arrival-rate',
            startRate: 5,
            timeUnit: '1s',
            preAllocatedVUs: 50,
            maxVUs: 400,
            stages: [
                { target: 20, duration: '1m' }, // people start arriving
                { target: 120, duration: '3m' }, // the reminder lands
                { target: 120, duration: '4m' }, // the plateau, where it hurts
                { target: 10, duration: '2m' }, // it thins out
            ],
        },
    },
    thresholds: {
        // Three seconds, because this carries a multi-megabyte file over what
        // is usually a phone connection.
        'http_req_duration{scenario:evening_rush}': ['p(95)<3000'],
        http_req_failed: ['rate<0.01'],
    },
};

export function setup() {
    return { token: login(__ENV.LOAD_EMAIL, __ENV.LOAD_PASSWORD) };
}

export default function (data) {
    const res = http.post(
        `${BASE_URL}/api/v1/challenge`,
        { photo: fakePhoto(), caption: 'load test' },
        authHeaders(data.token),
    );

    uploadDuration.add(res.timings.duration);

    // 201 and 422 are both healthy: the second is the one-per-day rule doing
    // its job, and the expensive half — transfer, decode, re-encode — has
    // already happened by the time that rule is reached. A 5xx is not healthy,
    // and neither is a timeout.
    check(res, {
        'upload handled': (r) => r.status === 201 || r.status === 422,
        'not a server error': (r) => r.status < 500,
    });

    sleep(1);
}

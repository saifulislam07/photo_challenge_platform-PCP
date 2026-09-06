import { check, sleep } from 'k6';
import http from 'k6/http';
import { BASE_URL, authHeaders, fakePhoto, login } from './lib/session.js';

/**
 * The last hour before submissions close.
 *
 * The worst-shaped traffic on the platform: everybody sitting on a draft hands
 * it in at once, and each one is a file upload plus a draft-limit check plus a
 * write. This writes far more than the other two scenarios, which is why the
 * thing to watch here is the database connection pool rather than CPU.
 */
export const options = {
    scenarios: {
        final_hour: {
            executor: 'ramping-arrival-rate',
            startRate: 2,
            timeUnit: '1s',
            preAllocatedVUs: 40,
            maxVUs: 300,
            stages: [
                { target: 10, duration: '2m' },
                { target: 80, duration: '2m' }, // the spike
                { target: 80, duration: '1m' },
                { target: 0, duration: '1m' }, // the window shuts
            ],
        },
    },
    thresholds: {
        http_req_duration: ['p(95)<3000'],
        http_req_failed: ['rate<0.01'],
    },
};

export function setup() {
    return {
        token: login(__ENV.LOAD_EMAIL, __ENV.LOAD_PASSWORD),
        exhibition: __ENV.LOAD_EXHIBITION,
    };
}

export default function (data) {
    const headers = authHeaders(data.token);

    // Read then write, which is what a member actually does: they open the
    // exhibition, see how many drafts they have left, then submit. Measuring
    // only the write would miss the read that always precedes it.
    const list = http.get(
        `${BASE_URL}/api/v1/exhibitions/${data.exhibition}/submissions`,
        headers,
    );

    check(list, { 'listed drafts': (r) => r.status === 200 });

    const create = http.post(
        `${BASE_URL}/api/v1/exhibitions/${data.exhibition}/submissions`,
        { photo: fakePhoto(), caption: 'load test entry' },
        headers,
    );

    // 422 is the draft limit, which is the rule working rather than a failure.
    check(create, {
        'submission handled': (r) => r.status === 201 || r.status === 422,
        'not a server error': (r) => r.status < 500,
    });

    sleep(2);
}

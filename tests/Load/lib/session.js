import { check } from 'k6';
import http from 'k6/http';

export const BASE_URL = __ENV.BASE_URL || 'http://localhost:8000';

/**
 * A bearer token for one virtual user.
 *
 * Through the API rather than the web login: k6 has no cookie jar worth the
 * name across iterations, and a token is what the mobile client uses anyway —
 * which is the traffic shape worth measuring.
 *
 * Called once in setup() rather than per iteration. Logging in each time would
 * measure bcrypt, and bcrypt is slow on purpose.
 */
export function login(email, password) {
    const res = http.post(
        `${BASE_URL}/api/v1/auth/login`,
        JSON.stringify({ email, password, device_name: 'k6' }),
        {
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
            },
        },
    );

    check(res, { 'logged in': (r) => r.status === 200 });

    return res.json('token');
}

export function authHeaders(token) {
    return {
        headers: {
            Authorization: `Bearer ${token}`,
            Accept: 'application/json',
        },
    };
}

/**
 * A JPEG of roughly the size members actually upload.
 *
 * Generated rather than read from disk so the script needs no fixture, and
 * sized deliberately: a 2KB test image measures the framework, not the image
 * pipeline, and the image pipeline is the thing under test.
 */
export function fakePhoto(sizeKb = 2500) {
    const bytes = new Uint8Array(sizeKb * 1024);

    // A real JPEG header, then noise. Noise rather than zeroes, because zeroes
    // compress to nothing over the wire and would understate the transfer.
    bytes.set([0xff, 0xd8, 0xff, 0xe0, 0x00, 0x10, 0x4a, 0x46, 0x49, 0x46], 0);

    for (let i = 10; i < bytes.length; i++) {
        bytes[i] = (i * 7919) % 256;
    }

    return http.file(bytes.buffer, 'shot.jpg', 'image/jpeg');
}

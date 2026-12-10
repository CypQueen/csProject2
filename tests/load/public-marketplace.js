import http from 'k6/http';
import { check, sleep } from 'k6';

const baseUrl = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const users = Number(__ENV.USERS || 50);
const duration = __ENV.DURATION || '1m';

export const options = {
    vus: users,
    duration,
    thresholds: {
        http_req_failed: ['rate<0.01'],
        http_req_duration: ['p(95)<2000'],
        checks: ['rate==1'],
    },
};

export default function () {
    const paths = ['/', '/products', '/products?q=gift'];
    if (__ENV.PRODUCT_PATH) paths.push(__ENV.PRODUCT_PATH);
    const response = http.get(`${baseUrl}${paths[Math.floor(Math.random() * paths.length)]}`);
    check(response, { 'response is successful': (result) => result.status === 200 });
    sleep(1);
}

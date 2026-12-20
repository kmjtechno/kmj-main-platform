import runpy
import unittest
from pathlib import Path

m = runpy.run_path(str(Path(__file__).with_name('elite-sales-route-check.py')))
sha = m['SHA']


class RouteCheck(unittest.TestCase):
    def test_stale_script_and_separate_socket(self):
        r = m['directives']('server_name staging.kmjtechno.com;\nroot ' + str(m['SITE']) + '/public;\n'
                            'fastcgi_param SCRIPT_FILENAME ' + str(m['PRIOR']) + '/public/index.php;\n'
                            'fastcgi_pass unix:/run/php/kmjstage-php84-fpm.sock;')
        self.assertEqual(r['NGINX_ROOT'], 'STAGE_LINK')
        self.assertEqual(r['SCRIPT_FILENAME'], 'PREVIOUS')
        self.assertEqual(r['FPM_SOCKET'], 'kmjstage-php84-fpm.sock')

    def test_unknown_values_not_printed(self):
        r = m['directives']('server_name staging.kmjtechno.com;\nroot /private-app;\nfastcgi_pass private-app;')
        self.assertNotIn('private-app', str(r))
        with self.assertRaises(ValueError):
            m['directives']('server_name staging.kmjtechno.com kmjtechno.com;')

    def test_mirror(self):
        value = '/var/lib/kmj-main-platform-stage-serving/' + sha + '/code/public/index.php'
        self.assertEqual(m['classify'](value, '/public/index.php'), 'MIRROR_' + sha[:12])

    def test_duplicate_header_and_fallback_body(self):
        hdr = [('X-KMJ-Deploy-SHA', sha)]
        for headers, expected in ((hdr, 'TARGET'), ([], 'MISSING'), (hdr * 2, 'INVALID_OR_DUPLICATE')):
            self.assertEqual(m['response_info'](200, headers, b'no form', '/contact-sales'), (200, expected, 'NO'))

    def test_sales_form_no_secrets(self):
        hdr = [('X-KMJ-Deploy-SHA', sha), ('Set-Cookie', 'private')]
        form = b'<form method="post" action="/contact-sales">' + b''.join(
            b'<input name="' + x + b'" value="private">' for x in
            (b'consent', b'email', b'reference', b'product', b'details', b'_token')) + b'</form>'
        self.assertEqual(m['response_info'](200, hdr, form, '/contact-sales'), (200, 'TARGET', 'YES'))
        self.assertEqual(m['response_info'](404, hdr, b'<!--' + form + b'-->', '/contact-sales'), (404, 'TARGET', 'NO'))


if __name__ == '__main__':
    unittest.main()

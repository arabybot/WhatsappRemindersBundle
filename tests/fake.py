"""Stands in for Meta's Cloud API and for ArabyBot's API.

Every request is a line of JSON in sent.txt. A file named answer decides what is answered: a number is the HTTP status,
"silence" closes the connection without an answer.
"""
import http.server
import json
import os


class Api(http.server.BaseHTTPRequestHandler):
    def do_POST(self):
        body = json.loads(self.rfile.read(int(self.headers['Content-Length'])))
        with open('sent.txt', 'a', encoding='utf-8') as sent:
            sent.write(json.dumps({'path': self.path, 'key': self.headers['Authorization'], 'body': body}, ensure_ascii=False) + '\n')
        answer = open('answer').read().strip() if os.path.exists('answer') else '200'
        if answer == 'silence':
            self.close_connection = True
            return
        if answer in ('200', '202'):
            said = {'messages': [{'id': 'wamid.1'}]}
        elif self.path == '/messages/template':
            said = {'success': False, 'error_code': 'TEMPLATE_NOT_FOUND', 'message': 'القالب غير موجود', 'message_en': 'No such template for ' + self.headers['Authorization']}
        else:
            said = {'error': {'message': 'Refused for ' + self.headers['Authorization'], 'code': 132001}}
        data = json.dumps(said).encode()
        self.send_response(int(answer))
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def log_message(self, *a):
        pass


http.server.ThreadingHTTPServer(('127.0.0.1', 8099), Api).serve_forever()

"""What a person does in Kimai, in a real browser."""
import subprocess

from playwright.sync_api import sync_playwright

PASSWORD = 'Test-only-password-1'


class Kimai:
    def __init__(self, base, folder, playwright, language='en', name='admin', **screen):
        self.base, self.folder, self.language, self.name = base, folder, language, name
        self.page = playwright.chromium.launch().new_context(**screen).new_page()
        self.errors = []
        self.page.on('pageerror', lambda e: self.errors.append(str(e)))
        self.open('/login')
        self.page.fill('[name=_username]', name)
        self.page.fill('[name=_password]', PASSWORD)
        self.page.locator('[name=_password]').press('Enter')
        self.page.wait_for_url(lambda url: 'login' not in url)

    def open(self, path):
        answer = self.page.goto(f'{self.base}/{self.language}{path}')
        return answer.status if answer else 0

    def text(self, selector='body'):
        return ' '.join(self.page.locator(selector).first.inner_text().split())

    def write(self, page, **values):
        """Fills fields that Kimai draws in pairs, a hidden name and a value, and saves their form."""
        self.open(page)
        self.page.evaluate('''values => {
            let form;
            for (const [name, value] of Object.entries(values)) {
                const hidden = [...document.querySelectorAll('input[type=hidden]')].find(i => i.value === name);
                const field = document.querySelector(`[name="${hidden.name.replace('[name]', '[value]')}"]`);
                if (field.type === 'checkbox') field.checked = value; else field.value = value;
                form = field.form;
            }
            form.submit();
        }''', values)
        self.page.wait_for_load_state()
        return self.text()

    def settings(self, **values):
        return self.write('/admin/system-config/', **{'whatsapp_reminders.' + name: value for name, value in values.items()})

    def choice(self, name):
        """The field of a person's own number, timer or day in the open preferences."""
        number = self.page.locator('input[autocomplete=tel]')
        ours = self.page.locator('fieldset', has=number).locator('input[type=checkbox]')
        return {'number': number, 'timer': ours.nth(0), 'day': ours.nth(1)}[name]

    def choose(self, number, timer, day):
        self.open(f'/profile/{self.name}/prefs')
        self.choice('number').fill(number)
        self.choice('timer').set_checked(timer, force=True)
        self.choice('day').set_checked(day, force=True)
        self.page.locator('form:has(input[autocomplete=tel]) input[type=submit]').click()
        self.page.wait_for_load_state()
        return self.text()

    def console(self, *command):
        done = subprocess.run(['php', 'bin/console', *command, '--env=prod', '--no-ansi'], cwd=self.folder, capture_output=True, text=True)
        return ' '.join((done.stdout + done.stderr).split())


def browser():
    return sync_playwright()


def sql(query):
    done = subprocess.run(['mysql', '-h', '127.0.0.1', '-u', 'root', '-pkimai', 'kimai', '-NBe', query], capture_output=True, text=True, check=True)
    return done.stdout.strip()


class Checks:
    bad = 0

    def __call__(self, what, good, shown=''):
        print('ok  ' if good else 'FAIL', what, '' if good else f'\n     {str(shown)[:1500]}', flush=True)
        self.bad += not good

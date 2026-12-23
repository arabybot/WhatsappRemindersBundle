"""test.py <address of Kimai> <its folder>, run in the folder above it, with fake.py running."""
import datetime
import glob
import json
import os
import subprocess
import sys

from kimai import Checks, Kimai, browser, sql

base, site = sys.argv[1:3]
ok = Checks()
RUN = 'kimai:whatsapp:remind'
STATE = f'{site}/var/data/whatsapp-reminders.json'
UTC = datetime.timezone.utc


def sent():
    return [json.loads(line) for line in open('sent.txt', encoding='utf-8')] if os.path.exists('sent.txt') else []


def texts(one):
    return [p['text'] for p in one['body']['template']['components'][0]['parameters']]


def answer(what):
    open('answer', 'w').write(what)


def preference(user, name, value):
    sql(f"DELETE FROM kimai2_user_preferences WHERE name='{name}' AND user_id=(SELECT id FROM kimai2_users WHERE username='{user}'); "
        f"INSERT INTO kimai2_user_preferences (user_id, name, value) SELECT id, '{name}', '{value}' FROM kimai2_users WHERE username='{user}'")


def clock(user, hour):
    """Puts a person in the time zone where it is this hour now, and gives the time there."""
    shift = (hour - datetime.datetime.now(UTC).hour + 11) % 24 - 11
    preference(user, 'timezone', f'Etc/GMT{-shift:+d}' if shift else 'UTC')
    return datetime.datetime.now(UTC) + datetime.timedelta(hours=shift)


def track(user, begin, hours=None):
    """A record that began at this time (UTC). Without hours, it still runs."""
    end = 'NULL' if hours is None else f"'{begin + datetime.timedelta(hours=hours):%Y-%m-%d %H:%M:%S}'"
    sql(f"SET sql_mode=''; INSERT INTO kimai2_timesheet (user, activity_id, project_id, start_time, end_time, duration, timezone, date_tz, rate) "
        f"SELECT u.id, 1, 1, '{begin:%Y-%m-%d %H:%M:%S}', {end}, {'NULL' if hours is None else hours * 3600}, 'UTC', '{begin:%Y-%m-%d}', 0 FROM kimai2_users u WHERE u.username='{user}'")


def new_day():
    """Forgets what was sent about days, as if it had never been asked."""
    if os.path.exists(STATE):
        kept = {k: v for k, v in json.load(open(STATE)).items() if not k.startswith('day ')}
        json.dump(kept, open(STATE, 'w'))


def ago(hours):
    return datetime.datetime.now(UTC) - datetime.timedelta(hours=hours)


sql("SET sql_mode=''; INSERT INTO kimai2_customers (id, name, visible, billable, country, currency, timezone) VALUES (1, 'Nile Studio', 1, 1, 'EG', 'EGP', 'Africa/Cairo'); "
    "INSERT INTO kimai2_projects (id, customer_id, name, visible, billable) VALUES (1, 1, 'Website', 1, 1); "
    "INSERT INTO kimai2_activities (id, name, visible, billable) VALUES (1, 'Design', 1, 1)")

with browser() as playwright:
    admin = Kimai(base, site, playwright)
    ok('without a token it says what is missing', 'There is no access token' in admin.console(RUN))
    page = admin.settings(token='tok-SECRET-1')
    ok('without a phone number ID too', 'There is no phone number ID' in admin.console(RUN), page)
    admin.settings(token='', phone_number_id='1098765')
    ok('saved empty, the token stays', sql("SELECT value FROM kimai2_configuration WHERE name='whatsapp_reminders.token'") == 'tok-SECRET-1')
    admin.open('/admin/system-config/')
    ok('and is not in the page', 'tok-SECRET-1' not in admin.page.content() and 'WhatsApp reminders' in admin.text() and 'whatsapp_reminders.title' not in admin.text(), admin.text())
    ok('nobody asked for a reminder: nothing is sent', 'Sent: 0. Not sent: 0.' in admin.console(RUN) and sent() == [])

    # A person's own choices.
    sara = Kimai(base, site, playwright, name='sara')
    clock('sara', 12)
    page = sara.write('/profile/sara/prefs', whatsapp_number='0100 123 4567', whatsapp_timer=True, whatsapp_day=False)
    ok('a number without its country is refused', 'whole number with the country code' in page, page)
    page = sara.write('/profile/sara/prefs', whatsapp_number='+٢٠ ١٠٠ ١٢٣ ٤٥٦٧', whatsapp_timer=True, whatsapp_day=False)
    sara.open('/profile/sara/prefs')
    ok('Arabic digits are read', sara.field('whatsapp_number').input_value() == '+٢٠ ١٠٠ ١٢٣ ٤٥٦٧' and sara.field('whatsapp_timer').is_checked() and not sara.field('whatsapp_day').is_checked(), page)
    ok('the fields have their texts', 'Remind me on WhatsApp of a timer' in sara.text() and 'whatsapp_reminders.' not in sara.text(), sara.text())

    # A timer that was left running.
    track('sara', ago(11.1))
    track('sara', ago(2))
    track('omar', ago(20))
    said = admin.console(RUN)
    ok('one reminder, for the old timer of the one who asked', 'Sent: 1. Not sent: 0.' in said and len(sent()) == 1, [said, sent()])
    if sent():
        one = sent()[0]
        print(json.dumps(one, ensure_ascii=False))
        ok('to Meta, with the token and the template', one['path'] == '/1098765/messages' and one['key'] == 'Bearer tok-SECRET-1' and one['body']['to'] == '201001234567'
           and one['body']['template']['name'] == 'kimai_reminder' and one['body']['template']['language'] == {'code': 'en'}, one)
        ok('the name, how long and what', texts(one)[0] == 'sara' and texts(one)[1].startswith('your timer has been running for 11:0') and '(Nile Studio / Website / Design)' in texts(one)[1], texts(one))
    ok('and only once', 'Sent: 0.' in admin.console(RUN) and len(sent()) == 1, sent())

    clock('sara', 23)
    track('sara', ago(12))
    ok('not at night', 'Sent: 0. Not sent: 0.' in admin.console(RUN) and len(sent()) == 1, sent())
    clock('sara', 8)
    ok('but in the morning', 'Sent: 1.' in admin.console(RUN) and len(sent()) == 2, sent())

    # What goes wrong.
    clock('sara', 12)
    track('sara', ago(13))
    answer('401')
    said = [admin.console(RUN) for _ in range(4)]
    ok('refused: three tries, one in each run', len(sent()) == 5 and 'Not sent: 1.' in said[2] and 'Not sent: 0.' in said[3], said)
    log = ''.join(open(f, encoding='utf-8').read() for f in glob.glob(f'{site}/var/log/prod*.log'))
    ok('the log says why, without the token or the number', 'Meta answered HTTP 401. Refused for Bearer …' in log and 'tok-SECRET' not in log and '201001234567' not in log and '201…67' in log, log[-1500:])
    track('sara', ago(14))
    answer('silence')
    said = [admin.console(RUN), admin.console(RUN)]
    ok('no answer: never sent twice', len(sent()) == 6 and 'Not sent: 1.' in said[0] and 'Not sent: 0.' in said[1], [said, len(sent())])
    answer('200')

    # A working day without time. Every day is a working day at first.
    now = clock('omar', 12)
    names = [(now - datetime.timedelta(days=back)).strftime('%A').lower() for back in range(7)]
    dates = [(now - datetime.timedelta(days=back)).strftime('%Y-%m-%d') for back in range(7)]
    sql('DELETE FROM kimai2_timesheet')
    sql(f"INSERT INTO kimai2_configuration (name, value) VALUES ('whatsapp_reminders.weekdays', '{','.join(names)}') ON DUPLICATE KEY UPDATE value=VALUES(value)")
    preference('omar', 'whatsapp_number', '0049 151 23456789')
    preference('omar', 'whatsapp_day', '1')
    before = len(sent())

    def day(what, expected):
        """Runs once more, and looks for a message about this date, or none."""
        global before
        new_day()
        said = admin.console(RUN)
        new = sent()[before:]
        before += len(new)
        good = not new if expected is None else len(new) == 1 and new[0]['body']['to'] == '4915123456789' and texts(new[0])[1] == f'no time was recorded on {expected}. Please add it while you still remember.'
        ok(what, good, [said, expected, new])

    def weekdays(chosen):
        sql(f"UPDATE kimai2_configuration SET value='{','.join(chosen)}' WHERE name='whatsapp_reminders.weekdays'")
        admin.console('cache:pool:clear', 'cache.app')

    admin.console('cache:pool:clear', 'cache.app')
    day('yesterday without time', dates[1])
    ok('and only once', 'Sent: 0.' in admin.console(RUN) and len(sent()) == before, sent()[before:])
    weekdays([names[0], names[3]])
    day('over a weekend: the last working day', dates[3])
    weekdays(names[1:])
    day('nothing on a day off', None)
    weekdays(names)
    clock('omar', 8)
    day('not before the chosen hour', None)
    clock('omar', 12)
    yesterday = datetime.datetime.strptime(dates[1], '%Y-%m-%d').replace(hour=10, tzinfo=UTC)
    track('omar', yesterday, 3)
    day('nothing when there is time', None)
    sql('DELETE FROM kimai2_timesheet')
    track('omar', yesterday)
    day('nor when a timer began that day', None)
    sql('DELETE FROM kimai2_timesheet')
    preference('omar', 'work_contract_type', 'day')
    for back, name in enumerate(names):
        preference('omar', 'work_' + name, '0' if back in (1, 2) else '28800')
    if dates[3][:4] == dates[0][:4]:
        day('with a contract, the contract decides', dates[3])

    # Through ArabyBot, in another language, with the token outside the database.
    sql("UPDATE kimai2_configuration SET value='ar' WHERE name='whatsapp_reminders.template_language'")
    admin.settings(provider='arabybot', template_language='ar', template='my_reminder')
    os.environ['WHATSAPP_REMINDERS_TOKEN'] = 'abk_from_environment'
    said = admin.console(RUN, '--test=omar')
    one = sent()[-1]
    ok('a test through ArabyBot', 'The message was accepted' in said and one['path'] == '/messages/template' and one['key'] == 'Bearer abk_from_environment'
       and one['body'] == {'to': '4915123456789', 'template': 'my_reminder', 'language': 'ar', 'variables': ['omar', 'هذه رسالة تجريبية. ستصل تذكيرات Kimai إلى هنا.']}, [said, one])
    answer('404')
    said = admin.console(RUN, '--test=omar')
    ok('that says why it failed', 'ArabyBot answered HTTP 404.' in said and 'abk_from' not in said, said)
    answer('202')
    ok('and when it is not known', 'does not know whether the message arrived' in admin.console(RUN, '--test=omar'))
    ok('no number, no test', 'no WhatsApp number' in admin.console(RUN, '--test=admin') and 'no user with this name' in admin.console(RUN, '--test=nobody'))

    for language, word in (('de', 'WhatsApp-Nummer'), ('fr', 'Numéro WhatsApp'), ('es', 'Número de WhatsApp'), ('ar', 'رقم واتساب')):
        sara.language = language
        sara.open('/profile/sara/prefs')
        ok(f'the choices in {language}', word in sara.text() and 'whatsapp_reminders.' not in sara.text(), sara.text())
    ok('one person cannot open the choices of another', sara.open('/profile/omar/prefs') == 403)
    ok('no script error in the browser', admin.errors + sara.errors == [], admin.errors + sara.errors)

log = ''.join(open(f, encoding='utf-8').read() for f in ['php.log', *glob.glob(f'{site}/var/log/prod*.log')] if os.path.exists(f))
ours = [line for line in log.splitlines() if 'hatsappReminders' in line and 'AccessDenied' not in line]
ok('no complaint in the logs', ours == [], '\n'.join(ours[:5]))
sys.exit(1 if ok.bad else 0)

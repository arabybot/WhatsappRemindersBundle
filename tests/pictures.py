"""pictures.py <address of Kimai> <its folder> <folder for pictures>"""
import sys

from kimai import Kimai, browser, sql

base, site, pictures = sys.argv[1:4]

with browser() as playwright:
    admin = Kimai(base, site, playwright, viewport={'width': 1280, 'height': 900}, device_scale_factor=1.5)
    admin.settings(provider='meta', phone_number_id='106540352242922', template='kimai_reminder', template_language='en')
    admin.open('/admin/system-config/edit/whatsapp_reminders')
    admin.page.screenshot(path=f'{pictures}/settings.png')
    sql("DELETE FROM kimai2_user_preferences WHERE name IN ('whatsapp_number', 'whatsapp_timer', 'whatsapp_day', 'timezone')")
    person = Kimai(base, site, playwright, name='sara', viewport={'width': 1280, 'height': 900}, device_scale_factor=1.5)
    for language, name in (('en', 'choices'), ('ar', 'choices-ar')):
        person.language = language
        person.write('/profile/sara/prefs', whatsapp_number='+20 100 123 4567', whatsapp_timer=True, whatsapp_day=True)
        person.open('/profile/sara/prefs')
        person.field('whatsapp_day').scroll_into_view_if_needed()
        person.page.wait_for_timeout(500)
        person.page.screenshot(path=f'{pictures}/{name}.png')

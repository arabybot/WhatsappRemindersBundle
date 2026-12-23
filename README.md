# WhatsApp Reminders for Kimai

Two things go missing in every time sheet: the timer that nobody stopped, and the day that nobody filled in. This plugin tells the person on WhatsApp, while they still remember, from your own business number.

- **A timer that was left running**: one message for each timer, once it has run for ten hours, or as many as you choose.
- **A working day without any time**: one message on the next working day, at an hour you choose.

> Time tracking reminder for Sara: your timer has been running for 10:15 hours (Nile Studio / Website / Design). Stop it or correct it if you forgot it.

![Each person's own choices in Kimai](https://raw.githubusercontent.com/arabybot/WhatsappRemindersBundle/main/.github/choices.png)

Nobody gets a message they did not ask for: **each person** writes their own number and ticks what they want, in their preferences in [Kimai](https://www.kimai.org). No message arrives between 22:00 and 7:00 in that person's time zone.

## What you need

- Kimai 2.40 or later.
- A number on the WhatsApp Business Platform. Send through [Meta's Cloud API](https://developers.facebook.com/docs/whatsapp/cloud-api/) with your own token, or through an [ArabyBot](https://arabybot.com/?lang=en) account. Meta charges for template messages by the recipient's country; ArabyBot is a paid service.
- A template that Meta approved, in the category *utility*, named `kimai_reminder`:

  ```
  Time tracking reminder for {{1}}: {{2}}
  This message was sent by your team's Kimai.
  ```

  The first variable is the person's name, the second the reminder. The reminders are written in the language of the template: English, German, French, Spanish or Arabic.

## Install

Put it in `var/plugins`:

```bash
cd /path/to/kimai/
git clone -b 1.0.0 --depth 1 https://github.com/arabybot/WhatsappRemindersBundle.git var/plugins/WhatsappRemindersBundle
bin/console kimai:reload --env=prod
```

Without git, download `WhatsappRemindersBundle-1.0.0.zip` from the [releases](https://github.com/arabybot/WhatsappRemindersBundle/releases), unpack it there and run the last line.

Then have it look every fifteen minutes, with a cronjob of the user that runs Kimai:

```bash
*/15 * * * * /path/to/kimai/bin/console kimai:whatsapp:remind --env=prod
```

## Set it up

1. In **System > Settings > WhatsApp reminders**, choose Meta or ArabyBot, and write the token, the phone number ID (only for Meta) and the template's name and language.
2. Open your own preferences, write your number with the country code and save.
3. Send yourself a test: `bin/console kimai:whatsapp:remind --test=your-username --env=prod`

The token is not shown again in the settings. To keep it out of the database, write it in Kimai's `.env` file instead, as `WHATSAPP_REMINDERS_TOKEN=…`.

## Which days are working days

A person's employment contract in Kimai decides, together with the public holidays and absences that other plugins add to it. For people without a contract, the weekdays in the settings do. After a weekend, the message on the first working day is about the last working day before it.

## When a message does not arrive

The command prints how many messages were sent and how many were not. The reason is in Kimai's log, without the token and with only a few digits of the number. A message that was refused is tried again in the next two runs. When it is not known whether it arrived, it is not sent again.

## What leaves your server

The person's number, their name in Kimai, and the text of the reminder, with the names of the customer, the project and the activity. It goes to Meta, or to ArabyBot and from there to Meta. Nothing is sent about people who did not ask for it.

## Tests

Each change runs on real installations of Kimai 2.40, 2.60, 2.77 and its main branch, with PHP 8.2 to 8.5, in a real browser, and through Kimai's own rules for code. See [tests](https://github.com/arabybot/WhatsappRemindersBundle/tree/main/tests).

## Questions

[Open an issue](https://github.com/arabybot/WhatsappRemindersBundle/issues) or write to support@arabybot.com.

## License

MIT. Made by [ArabyBot](https://arabybot.com/?lang=en), a business messaging platform from Cairo. WhatsApp is a trademark of Meta.

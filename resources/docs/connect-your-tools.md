Everything here is connected with **your own accounts**, by an account owner or admin, under **Settings > Integrations** (and **Lead sources** or **Your other tools** where said). Keys and passwords are stored encrypted and never shown again. You do not need all of them: a website form and email are enough to start.

## What you need for each

| Tool | You need | Where in {{app}} |
|---|---|---|
| Website form | Access to your website | Lead sources |
| Email from your address | SMTP details of your email service | Integrations > Your own email account |
| Slack alerts | An incoming webhook address | Integrations > Alerts in Slack |
| WhatsApp | A Meta business account, a number, a permanent access token | Integrations > Your own Meta app, then WhatsApp |
| Facebook and Instagram leads | A Facebook Page and its access token | Integrations > Your own Meta app, then Lead sources |
| Google Ads leads | A lead form in Google Ads | Lead sources |
| Zoom Phone | A Zoom Phone licence and a Zoom admin | Integrations > Phone calls |
| HubSpot, Pipedrive, Google Sheet | A token or a web address | Your other tools |
| AI help | An OpenAI or Anthropic API key | Integrations > Your own AI key |

## Email from your own address

1. In your email service, find the **SMTP settings**. Google Workspace and Microsoft 365 usually need an "app password" or SMTP sign-in switched on by an administrator.
2. Enter the server name, port (587, 465 or 2525), user name, password and the address to send from.
3. Save, then press **Send me a test email**. Check the inbox and the spam folder.
4. Ask whoever looks after your domain to set up SPF and DKIM for the service, or messages may land in spam.

Confirm-your-address, password and invitation emails always come from {{app}}'s own service.

## Slack alerts

1. In Slack, add the **Incoming Webhooks** app to the channel you want.
2. Copy the address that starts with `https://hooks.slack.com/`.
3. Paste it, save, and press **Send a test message**.

## WhatsApp

1. Open a Meta business account at business.facebook.com and verify your business.
2. At developers.facebook.com create an app of type **Business** and add the **WhatsApp** product.
3. In {{app}}, paste the app's **App secret** under **Your own Meta app** and save. Two addresses and a verify token appear.
4. In the Meta app, open **Webhooks**, paste the WhatsApp address and the verify token, and subscribe to **messages**.
5. Copy the **Phone number ID** and create a **permanent access token** (a system user token), and paste both into the WhatsApp card.
6. Press **Check with Meta**. It should name your number.
7. Write your first-message template in Meta and, once approved, enter its name.

Meta charges your account for conversations.

## Facebook and Instagram lead ads

1. Do steps 1 to 3 of WhatsApp (one Meta app serves both).
2. In the app's **Webhooks**, add the **Page** object with the lead ads address and the verify token, and subscribe to **leadgen**.
3. Create a Page access token that may read leads.
4. Under **Lead sources**, open a source, press **Connect**, and enter the Page number and token. {{app}} checks them with Facebook at once.

Meta may require an app review before leads from other people's Pages can be read. Check Meta's current rules.

## Google Ads lead forms

Open the source under **Lead sources** and copy the webhook address and key into the lead form's **Lead delivery** settings in Google Ads. Send Google's test lead.

## Zoom Phone

Follow the steps on the **Phone calls** card. A secret token from your Zoom app gets call events; a Server-to-Server OAuth app adds call history and recordings. Press **Check with Zoom**.

## HubSpot, Pipedrive and Google Sheets

Open **Settings > Your other tools**, choose the tool, paste its token or address and press **Test**. A copy of each new lead is sent; nothing comes back.

## AI help

1. Create an API key in your OpenAI or Anthropic account, and set a spending limit there.
2. Choose the service, paste the key, tick the agreement and save.
3. Press **Check the key**. This sends no customer text.

Tell your customers in your privacy notice that enquiry text is processed by that service.

## If something does not work

The **Deliveries** page shows every request that reached {{app}}, and the **Outbox** shows every message it tried to send, with the reason when it failed.

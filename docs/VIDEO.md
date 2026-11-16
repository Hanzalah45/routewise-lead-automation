# Home page walkthrough video

`public/videos/walkthrough.mp4` (32 seconds, 1920 x 1080, silent, about 1 MB) and its poster `walkthrough.jpg` are shown by the home page: when the file exists, a "Watch the walkthrough" button appears in the hero and opens it in a dialog. Delete the file and the button disappears.

## How it was made

The video is code, not a screen recording. It lives in `marketing-video/` (Remotion, React) and uses the same fonts and colours as the site: Bricolage Grotesque, Instrument Sans, IBM Plex Mono, brand green `#134e3a`, terracotta only for the clock and the miss.

Scenes: the claim, one enquiry from arrival to reply (scored, owner, 5-minute clock, deadline passed, next person told, replied), the owner's view, and the closing line. The content matches the home page demo.

## Change or re-render it

```bash
cd marketing-video
npm install
npx remotion studio                       # preview and edit
npx remotion render Walkthrough out/walkthrough.mp4 --codec=h264 --crf=26
npx remotion still Walkthrough out/walkthrough.jpg --frame=300 --image-format=jpeg --jpeg-quality=85
```

Then copy both files into `public/videos/`. The text, names and timings are in `marketing-video/src/Composition.tsx`.

## Licence

Remotion is free for individuals and for teams of up to three people; a company with a larger team needs a Remotion company licence (see remotion.dev/docs/license/pricing). Check that before the video is used commercially, or replace it with a screen recording of the real app.

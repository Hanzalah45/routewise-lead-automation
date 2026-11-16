import React from "react";
import { AbsoluteFill, Easing, Img, Sequence, interpolate, staticFile, useCurrentFrame } from "remotion";
import { loadFont as loadBricolage } from "@remotion/google-fonts/BricolageGrotesque";
import { loadFont as loadSans } from "@remotion/google-fonts/InstrumentSans";
import { loadFont as loadMono } from "@remotion/google-fonts/IBMPlexMono";

const display = loadBricolage("normal", { weights: ["600", "700"], subsets: ["latin"] }).fontFamily;
const sans = loadSans("normal", { weights: ["400", "500", "600"], subsets: ["latin"] }).fontFamily;
const mono = loadMono("normal", { weights: ["400", "500"], subsets: ["latin"] }).fontFamily;

const C = { paper: "#f8f6f1", ink: "#141715", muted: "#6f736b", brand: "#134e3a", dark: "#123f31", terra: "#b8451a", ok: "#1f6b50", rule: "#e0dbcf" };
const smooth = Easing.bezier(0.16, 1, 0.3, 1);
const clamp = { extrapolateLeft: "clamp", extrapolateRight: "clamp" } as const;
const prog = (f: number, a: number, b: number) => interpolate(f, [a, b], [0, 1], { ...clamp, easing: smooth });
const FPS = 30;

type Shot = { label: string; title: string; text: string; img: string; origin: string; seconds: number };

// Order and wording follow the home page tour index. Every screen is the real portal with demo data.
export const SHOTS: Shot[] = [
  { label: "Capture", title: "Every source has its own signed address", text: "Forms, Meta lead ads and tools like n8n send enquiries here. Unsigned requests are rejected.", img: "sources-2000.webp", origin: "50% 12%", seconds: 8 },
  { label: "Understand", title: "Every lead shows its score and owner", text: "Hot, warm or cold, with the source, the owner and the status in one row.", img: "leads-2000.webp", origin: "50% 12%", seconds: 7 },
  { label: "Understand", title: "You write the scoring rules", text: "Each rule adds or removes points. Test a made-up lead before you save.", img: "scoring-2000.webp", origin: "50% 12%", seconds: 8 },
  { label: "Assign and time", title: "One page for every lead", text: "The message, the reading of it, the owner and the deadline sit together.", img: "lead-escalated-2000.webp", origin: "50% 12%", seconds: 8 },
  { label: "Assign and time", title: "You set the reply deadline", text: "Set it by tier, with working hours. A miss moves the lead to the next person.", img: "sla-2000.webp", origin: "50% 12%", seconds: 8 },
  { label: "Capture", title: "Duplicates are linked, not repeated", text: "A repeat enquiry joins the first one and is not sent to the CRM twice.", img: "lead-replied-2000.webp", origin: "50% 12%", seconds: 7 },
  { label: "Track", title: "Every deal on one board", text: "Move a deal with the menu on its card. See open and weighted value for each stage.", img: "deals-2000.webp", origin: "50% 12%", seconds: 7 },
  { label: "Track", title: "Contacts and companies", text: "One record per person, with notes, calls, meetings and tasks.", img: "contacts-2000.webp", origin: "50% 12%", seconds: 6 },
  { label: "Track", title: "Simple rules do the routine", text: "For example, create a task for every hot lead. Each run is recorded.", img: "automations-2000.webp", origin: "50% 12%", seconds: 6 },
  { label: "Track", title: "Reports for the owner", text: "Open and weighted value, forecast by month, win rate and where deals stall.", img: "pipeline-report-2000.webp", origin: "50% 12%", seconds: 7 },
  { label: "Track", title: "Which source answers fastest", text: "Received, hot, saved to the CRM and median first contact, for each source.", img: "source-report-2000.webp", origin: "50% 12%", seconds: 6 },
  { label: "Track", title: "What needs attention now", text: "Overdue leads, speed to lead and the flow of enquiries on one screen.", img: "dashboard-2000.webp", origin: "50% 12%", seconds: 7 },
];
const TOTAL = SHOTS.length + 1; // plus the team and privacy scene

const Progress: React.FC<{ index: number; f: number; dur: number }> = ({ index, f, dur }) => (
  <div style={{ position: "absolute", left: 120, right: 120, bottom: 54, display: "flex", gap: 8 }}>
    {Array.from({ length: TOTAL }).map((_, i) => {
      const fill = i < index ? 1 : i === index ? interpolate(f, [0, dur], [0, 1], clamp) : 0;
      return (
        <div key={i} style={{ flex: 1, height: 6, borderRadius: 3, background: "#e0dbcf", overflow: "hidden" }}>
          <div style={{ width: `${fill * 100}%`, height: "100%", background: C.brand }} />
        </div>
      );
    })}
  </div>
);

const Caption: React.FC<{ n: number; label: string; title: string; text: string; f: number }> = ({ n, label, title, text, f }) => {
  const a = prog(f, 4, 26);
  const b = prog(f, 14, 38);
  return (
    <div style={{ position: "absolute", left: 120, top: 0, bottom: 0, width: 640, display: "flex", flexDirection: "column", justifyContent: "center" }}>
      <div style={{ fontFamily: sans, fontWeight: 600, fontSize: 30, color: C.brand, opacity: a }}>
        {n} of {TOTAL} · {label}
      </div>
      <div style={{ fontFamily: display, fontWeight: 700, fontSize: 80, lineHeight: 1.04, letterSpacing: "-0.028em", color: C.ink, marginTop: 22, opacity: a, translate: `0px ${(1 - a) * 24}px` }}>{title}</div>
      <div style={{ fontFamily: sans, fontSize: 38, lineHeight: 1.38, color: "#4d514b", marginTop: 28, opacity: b, translate: `0px ${(1 - b) * 20}px` }}>{text}</div>
    </div>
  );
};

const ShotScene: React.FC<{ shot: Shot; index: number; dur: number }> = ({ shot, index, dur }) => {
  const f = useCurrentFrame();
  const inP = prog(f, 0, 24);
  const outP = 1 - prog(f, dur - 12, dur);
  const zoom = interpolate(f, [0, dur], [1, 1.05], { ...clamp, easing: Easing.inOut(Easing.cubic) });
  return (
    <AbsoluteFill style={{ backgroundColor: C.paper, opacity: outP }}>
      <div style={{ position: "absolute", width: 1100, height: 1100, borderRadius: "50%", background: "#dde8df", right: -420, top: -380, opacity: 0.7 }} />
      <Caption n={index + 1} label={shot.label} title={shot.title} text={shot.text} f={f} />
      <div style={{ position: "absolute", left: 820, top: 150, width: 1000, borderRadius: 20, background: "#fff", border: "1px solid rgba(20,23,21,0.1)", boxShadow: "0 2px 4px rgba(20,23,21,0.06), 0 30px 60px -20px rgba(20,23,21,0.3), 0 80px 140px -50px rgba(20,23,21,0.4)", overflow: "hidden", opacity: inP, translate: `${(1 - inP) * 70}px 0px` }}>
        <div style={{ height: 46, background: "#f3f1ea", borderBottom: "1px solid #ece8de", display: "flex", alignItems: "center", gap: 9, padding: "0 18px", fontFamily: sans, fontSize: 20, color: "#7b7e76" }}>
          <i style={{ width: 12, height: 12, borderRadius: 6, background: "#d8d3c6" }} />
          <i style={{ width: 12, height: 12, borderRadius: 6, background: "#d8d3c6" }} />
          <i style={{ width: 12, height: 12, borderRadius: 6, background: "#d8d3c6" }} />
          <span style={{ marginLeft: 12 }}>Routewise</span>
        </div>
        <div style={{ height: 690, overflow: "hidden" }}>
          <Img src={staticFile(`shots/${shot.img}`)} style={{ width: 1000, display: "block", transformOrigin: shot.origin, scale: zoom }} />
        </div>
      </div>
      <Progress index={index} f={f} dur={dur} />
    </AbsoluteFill>
  );
};

const TeamScene: React.FC<{ dur: number }> = ({ dur }) => {
  const f = useCurrentFrame();
  const outP = 1 - prog(f, dur - 12, dur);
  const roles = ["Owner", "Admin", "Manager", "Member", "Viewer"];
  const logs = ["10:11 · Nadia changed Imran’s role to Manager", "10:14 · Imran exported 12 contacts", "10:20 · Consent withdrawn, reminders stopped"];
  return (
    <AbsoluteFill style={{ backgroundColor: C.paper, opacity: outP }}>
      <div style={{ position: "absolute", width: 1100, height: 1100, borderRadius: "50%", background: "#dde8df", right: -420, top: -380, opacity: 0.7 }} />
      <Caption n={TOTAL} label="Team and privacy" title="Your team, your data" text="Five roles decide who sees what. An audit log keeps the record, and consent, export and erasure are built in." f={f} />
      <div style={{ position: "absolute", left: 820, top: 190, width: 1000, borderRadius: 20, background: "#fff", border: "1px solid rgba(20,23,21,0.1)", boxShadow: "0 30px 60px -20px rgba(20,23,21,0.3)", padding: 48 }}>
        <div style={{ fontFamily: sans, fontWeight: 600, fontSize: 26, color: "#62655f", marginBottom: 20 }}>Roles</div>
        <div style={{ display: "flex", gap: 14, flexWrap: "wrap" }}>
          {roles.map((r, i) => {
            const p = prog(f, 14 + i * 8, 34 + i * 8);
            return <span key={r} style={{ fontFamily: sans, fontWeight: 600, fontSize: 30, padding: "14px 30px", borderRadius: 14, background: i === 0 ? C.brand : "#e7efe9", color: i === 0 ? "#fff" : "#1c4a38", opacity: p, translate: `0px ${(1 - p) * 14}px` }}>{r}</span>;
          })}
        </div>
        <div style={{ fontFamily: sans, fontWeight: 600, fontSize: 26, color: "#62655f", margin: "46px 0 16px" }}>Audit log</div>
        <div style={{ display: "grid", gap: 12 }}>
          {logs.map((l, i) => {
            const p = prog(f, 60 + i * 14, 80 + i * 14);
            return <div key={l} style={{ fontFamily: mono, fontSize: 25, color: "#4d514b", opacity: p, translate: `0px ${(1 - p) * 10}px` }}>{l}</div>;
          })}
        </div>
        <div style={{ display: "flex", gap: 16, marginTop: 46 }}>
          {["Consent given", "Export", "Erase"].map((b, i) => {
            const p = prog(f, 110 + i * 10, 130 + i * 10);
            return <span key={b} style={{ fontFamily: sans, fontWeight: 600, fontSize: 28, padding: "14px 28px", borderRadius: 12, border: `2px solid ${i === 0 ? C.ok : "#cfc9b9"}`, color: i === 0 ? C.ok : C.ink, opacity: p }}>{b}</span>;
          })}
        </div>
      </div>
      <Progress index={TOTAL - 1} f={f} dur={dur} />
    </AbsoluteFill>
  );
};

const Intro: React.FC = () => {
  const f = useCurrentFrame();
  const a = prog(f, 4, 28);
  const b = prog(f, 22, 46);
  return (
    <AbsoluteFill style={{ backgroundColor: C.paper, padding: "0 140px", justifyContent: "center" }}>
      <Img src={staticFile("logo.png")} style={{ width: 340, opacity: a, marginBottom: 60 }} />
      <div style={{ fontFamily: display, fontWeight: 700, fontSize: 140, lineHeight: 1.02, letterSpacing: "-0.03em", color: C.ink, opacity: a, translate: `0px ${(1 - a) * 28}px` }}>The portal tour</div>
      <div style={{ fontFamily: display, fontWeight: 600, fontSize: 80, lineHeight: 1.1, letterSpacing: "-0.02em", color: C.muted, marginTop: 20, opacity: b, translate: `0px ${(1 - b) * 24}px` }}>13 tools, 6 jobs, one screen at a time</div>
    </AbsoluteFill>
  );
};

const Outro: React.FC = () => {
  const f = useCurrentFrame();
  const a = prog(f, 4, 28);
  const b = prog(f, 24, 48);
  return (
    <AbsoluteFill style={{ backgroundColor: C.dark, padding: "0 140px", justifyContent: "center" }}>
      <div style={{ fontFamily: display, fontWeight: 700, fontSize: 128, lineHeight: 1.04, letterSpacing: "-0.03em", color: "#fff", opacity: a, translate: `0px ${(1 - a) * 28}px`, maxWidth: 1500 }}>See your own enquiries on the clock</div>
      <div style={{ marginTop: 64, opacity: b, display: "flex", alignItems: "center", gap: 40 }}>
        <div style={{ background: "#f8f6f1", color: C.dark, fontFamily: sans, fontWeight: 600, fontSize: 40, padding: "24px 52px", borderRadius: 16 }}>Book a walkthrough</div>
      </div>
    </AbsoluteFill>
  );
};

export const tourDuration = () => 4 * FPS + SHOTS.reduce((n, s) => n + s.seconds * FPS, 0) + 8 * FPS + 4 * FPS;

export const PortalTour: React.FC = () => {
  let at = 0;
  const intro = 4 * FPS;
  const blocks: React.ReactNode[] = [];
  blocks.push(<Sequence key="intro" from={at} durationInFrames={intro} name="Intro"><Intro /></Sequence>);
  at += intro;
  SHOTS.forEach((s, i) => {
    const dur = s.seconds * FPS;
    blocks.push(<Sequence key={s.title} from={at} durationInFrames={dur} name={s.title}><ShotScene shot={s} index={i} dur={dur} /></Sequence>);
    at += dur;
  });
  const teamDur = 8 * FPS;
  blocks.push(<Sequence key="team" from={at} durationInFrames={teamDur} name="Team and privacy"><TeamScene dur={teamDur} /></Sequence>);
  at += teamDur;
  blocks.push(<Sequence key="outro" from={at} durationInFrames={4 * FPS} name="Closing"><Outro /></Sequence>);
  return <AbsoluteFill style={{ backgroundColor: C.paper }}>{blocks}</AbsoluteFill>;
};

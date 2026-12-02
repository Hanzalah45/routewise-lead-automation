import React from "react";
import {
  AbsoluteFill,
  Easing,
  Img,
  Sequence,
  interpolate,
  staticFile,
  useCurrentFrame,
} from "remotion";
import { loadFont as loadBricolage } from "@remotion/google-fonts/BricolageGrotesque";
import { loadFont as loadSans } from "@remotion/google-fonts/InstrumentSans";
import { loadFont as loadMono } from "@remotion/google-fonts/IBMPlexMono";

const display = loadBricolage("normal", { weights: ["600", "700"], subsets: ["latin"] }).fontFamily;
const sans = loadSans("normal", { weights: ["400", "500", "600"], subsets: ["latin"] }).fontFamily;
const mono = loadMono("normal", { weights: ["400", "500"], subsets: ["latin"] }).fontFamily;

const C = {
  paper: "#f8f6f1",
  paper2: "#efece4",
  ink: "#141715",
  muted: "#6f736b",
  brand: "#134e3a",
  dark: "#123f31",
  terra: "#b8451a",
  ok: "#1f6b50",
  rule: "#e0dbcf",
  chip: "#e7efe9",
};

const smooth = Easing.bezier(0.16, 1, 0.3, 1);
const clamp = { extrapolateLeft: "clamp", extrapolateRight: "clamp" } as const;

// 0 to 1 between two frames
const prog = (f: number, a: number, b: number) =>
  interpolate(f, [a, b], [0, 1], { ...clamp, easing: smooth });

const fmt = (s: number) => {
  const t = Math.max(0, Math.round(s));
  return `${String(Math.floor(t / 60)).padStart(2, "0")}:${String(t % 60).padStart(2, "0")}`;
};

// ------------------------------------------------------------------ scene 1: the claim
const Title: React.FC = () => {
  const f = useCurrentFrame();
  const a = prog(f, 5, 30);
  const b = prog(f, 22, 48);
  return (
    <AbsoluteFill style={{ backgroundColor: C.paper, padding: "0 140px", justifyContent: "center" }}>
      <Img
        src={staticFile("logo.png")}
        style={{ width: 360, opacity: a, translate: `0px ${(1 - a) * 20}px`, marginBottom: 70 }}
      />
      <div style={{ fontFamily: display, fontWeight: 700, fontSize: 150, lineHeight: 1.02, letterSpacing: "-0.03em", color: C.ink, opacity: a, translate: `0px ${(1 - a) * 30}px` }}>
        Every enquiry answered
      </div>
      <div style={{ fontFamily: display, fontWeight: 600, fontSize: 150, lineHeight: 1.02, letterSpacing: "-0.03em", color: C.muted, opacity: b, translate: `0px ${(1 - b) * 30}px` }}>
        None left to chance
      </div>
    </AbsoluteFill>
  );
};

// ------------------------------------------------------------------ scene 2 to 4: one enquiry, start to finish
const RING_R = 118;
const RING_C = 2 * Math.PI * RING_R;

const Chip: React.FC<{ at: number; f: number; hot?: boolean; children: React.ReactNode }> = ({ at, f, hot, children }) => {
  const p = prog(f, at, at + 16);
  return (
    <span
      style={{
        opacity: p,
        translate: `0px ${(1 - p) * 10}px`,
        scale: 0.9 + 0.1 * p,
        display: "inline-block",
        fontFamily: sans,
        fontSize: 26,
        fontWeight: hot ? 600 : 500,
        padding: "8px 18px",
        borderRadius: 999,
        background: hot ? "#fde8dc" : C.chip,
        color: hot ? "#9a3a14" : "#1c4a38",
        marginRight: 12,
        marginBottom: 10,
      }}
    >
      {children}
    </span>
  );
};

const Story: React.FC = () => {
  const f = useCurrentFrame(); // local frame, 0 to 570

  // phase captions on the left
  const phases: { from: number; to: number; title: string; sub: string }[] = [
    { from: 0, to: 140, title: "A new enquiry arrives", sub: "Scored on rules you can read, with the reasons kept" },
    { from: 140, to: 330, title: "It gets an owner and a clock", sub: "Chosen by area, work type and who has room today" },
    { from: 330, to: 430, title: "Nobody replied in time", sub: "The miss is recorded and the next person is told" },
    { from: 430, to: 570, title: "Answered, with the reason on record", sub: "The owner sees how fast, and who, at a glance" },
  ];
  const current = phases.find((p) => f >= p.from && f < p.to) ?? phases[phases.length - 1];
  const capIn = prog(f, current.from + 2, current.from + 22);
  const capOut = f >= current.to - 14 ? 1 - prog(f, current.to - 14, current.to) : 1;

  // timeline of the story
  const leadIn = prog(f, 14, 44);
  const scoreIn = prog(f, 105, 125);
  const ownerIn = prog(f, 150, 175);
  const missed = f >= 330;
  const moved = f >= 380;
  const replied = f >= 430;

  // the clock: 5:00 for the first owner counts down (accelerated), then a fresh 5:00 for the next
  let left = 300;
  if (f >= 180 && f < 330) left = 300 * (1 - (f - 180) / 150);
  else if (f >= 330 && f < 380) left = 0;
  else if (f >= 380 && f < 430) left = 300 - 40 * ((f - 380) / 50);
  else if (f >= 430) left = 252;
  const ringProgress = left / 300;
  const clockOn = prog(f, 165, 190);
  const urgent = (f >= 180 && f < 380 && left < 90) || missed && !moved;
  const ringColour = replied ? C.ok : urgent ? C.terra : C.ok;
  const stateText = replied ? "Answered on time" : moved ? "Ryan has it" : missed ? "Deadline passed" : f >= 180 ? "Clock running" : "Waiting";

  const pulse = missed && !moved ? 1 + 0.04 * Math.sin((f - 330) / 3) : 1;

  const logs: { at: number; text: string; colour?: string }[] = [
    { at: 110, text: "10:02 · Received and scored 82" },
    { at: 170, text: "10:03 · Given to Olivia, 5 min to reply" },
    { at: 330, text: "10:08 · Deadline passed", colour: C.terra },
    { at: 385, text: "10:08 · Moved to Ryan, fresh 5 min" },
    { at: 435, text: "10:09 · Ryan replied in 48 s", colour: C.ok },
  ];

  const ownerName = moved ? "Ryan, practice manager" : "Olivia, reception";
  const ownerLetter = moved ? "I" : "N";
  const ownerColour = moved ? C.terra : C.brand;
  const reason = moved ? "Next best owner with room to answer" : "Covers this area and has room today";

  const phoneIn = prog(f, 335, 360) * (1 - prog(f, 430, 450));

  return (
    <AbsoluteFill style={{ backgroundColor: C.paper }}>
      {/* soft backdrop shape */}
      <div style={{ position: "absolute", width: 1100, height: 1100, borderRadius: "50%", background: "#dde8df", right: -380, top: -300, opacity: 0.8 }} />

      {/* left: what is happening */}
      <div style={{ position: "absolute", left: 120, top: 0, bottom: 0, width: 700, display: "flex", flexDirection: "column", justifyContent: "center", opacity: capIn * capOut, translate: `0px ${(1 - capIn) * 24}px` }}>
        <div style={{ fontFamily: display, fontWeight: 700, fontSize: 92, lineHeight: 1.04, letterSpacing: "-0.028em", color: C.ink }}>{current.title}</div>
        <div style={{ fontFamily: sans, fontSize: 40, lineHeight: 1.35, color: "#4d514b", marginTop: 30, maxWidth: 640 }}>{current.sub}</div>
      </div>

      {/* right: the product window */}
      <div style={{ position: "absolute", left: 900, top: 70, width: 900, borderRadius: 22, background: "#fff", border: "1px solid rgba(20,23,21,0.1)", boxShadow: "0 2px 4px rgba(20,23,21,0.06), 0 30px 60px -20px rgba(20,23,21,0.3), 0 80px 140px -50px rgba(20,23,21,0.4)", overflow: "hidden", scale: 0.96 + 0.04 * prog(f, 0, 30), opacity: prog(f, 0, 20) }}>
        <div style={{ height: 54, background: "#f3f1ea", borderBottom: "1px solid #ece8de", display: "flex", alignItems: "center", gap: 10, padding: "0 20px", fontFamily: sans, fontSize: 22, color: "#7b7e76" }}>
          <i style={{ width: 14, height: 14, borderRadius: 7, background: "#d8d3c6" }} />
          <i style={{ width: 14, height: 14, borderRadius: 7, background: "#d8d3c6" }} />
          <i style={{ width: 14, height: 14, borderRadius: 7, background: "#d8d3c6" }} />
          <span style={{ marginLeft: 14 }}>HizFlow · Enquiries</span>
        </div>
        <div style={{ display: "flex", gap: 36, padding: 32, background: "#fcfbf8" }}>
          <div style={{ flex: 1, minWidth: 0 }}>
            {/* the enquiry */}
            <div style={{ border: "1px solid #e3ddcd", borderRadius: 18, padding: "26px 30px", background: "#fff", boxShadow: "0 14px 30px -20px rgba(20,23,21,0.5)", opacity: leadIn, translate: `0px ${(1 - leadIn) * 40}px` }}>
              <div style={{ fontFamily: sans, fontSize: 22, fontWeight: 600, color: "#62655f" }}>Website form · 10:02</div>
              <div style={{ fontFamily: display, fontWeight: 700, fontSize: 40, margin: "6px 0", color: C.ink }}>Sarah Johnson</div>
              <div style={{ fontFamily: sans, fontSize: 28, lineHeight: 1.4, color: "#4d514b" }}>“Hi, I’d like a dental cleaning this week. Is Thursday free?”</div>
              <div style={{ marginTop: 22, minHeight: 56 }}>
                <Chip f={f} at={60} hot>Hot · 82</Chip>
                <Chip f={f} at={74}>Asks for an appointment</Chip>
                <Chip f={f} at={88}>Wants it this week</Chip>
                <Chip f={f} at={102}>Phone given</Chip>
              </div>
              <div style={{ marginTop: 20, paddingTop: 20, borderTop: "1px dashed #e3ddcd", opacity: ownerIn, display: "flex", alignItems: "center", gap: 18 }}>
                <span style={{ width: 54, height: 54, borderRadius: 27, background: ownerColour, color: "#fff", display: "grid", placeItems: "center", fontFamily: sans, fontWeight: 700, fontSize: 24 }}>{ownerLetter}</span>
                <div>
                  <div style={{ fontFamily: sans, fontWeight: 600, fontSize: 28, color: C.ink }}>{ownerName}</div>
                  <div style={{ fontFamily: sans, fontSize: 22, color: "#62655f" }}>Because: {reason}</div>
                </div>
              </div>
            </div>

            {/* the record */}
            <div style={{ marginTop: 22, display: "grid", gap: 6 }}>
              {logs.map((l) => {
                const p = prog(f, l.at, l.at + 14);
                return (
                  <div key={l.at} style={{ fontFamily: mono, fontSize: 21, whiteSpace: "nowrap", color: l.colour ?? "#62655f", opacity: p, translate: `0px ${(1 - p) * 10}px` }}>
                    {l.text}
                  </div>
                );
              })}
            </div>
          </div>

          {/* the clock */}
          <div style={{ width: 280, display: "flex", flexDirection: "column", alignItems: "center", paddingTop: 10, opacity: clockOn, scale: pulse }}>
            <div style={{ position: "relative", width: 260, height: 260 }}>
              <svg width="260" height="260" viewBox="0 0 260 260">
                <circle cx="130" cy="130" r={RING_R} fill="none" stroke="#e7e2d5" strokeWidth="14" />
                <circle cx="130" cy="130" r={RING_R} fill="none" stroke={ringColour} strokeWidth="14" strokeLinecap="round" strokeDasharray={RING_C} strokeDashoffset={RING_C * (1 - ringProgress)} transform="rotate(-90 130 130)" />
              </svg>
              <div style={{ position: "absolute", inset: 0, display: "grid", placeContent: "center", textAlign: "center" }}>
                <div style={{ fontFamily: mono, fontWeight: 500, fontSize: 56, letterSpacing: "-0.02em", color: urgent && !replied ? C.terra : C.ink }}>{replied ? "00:48" : fmt(left)}</div>
                <div style={{ fontFamily: sans, fontSize: 20, color: "#6a6d66", marginTop: 4 }}>{replied ? "replied in" : "to reply"}</div>
              </div>
            </div>
            <div style={{ marginTop: 22, fontFamily: sans, fontWeight: 600, fontSize: 26, color: ringColour, textAlign: "center" }}>{stateText}</div>
          </div>
        </div>
      </div>

      {/* the alert the next person gets */}
      <div style={{ position: "absolute", left: 1400, top: 720, width: 400, background: "#fff", border: "1px solid rgba(20,23,21,0.08)", borderRadius: 22, padding: "22px 26px", boxShadow: "0 4px 8px rgba(20,23,21,0.08), 0 40px 70px -24px rgba(20,23,21,0.5)", opacity: phoneIn, translate: `0px ${(1 - phoneIn) * 30}px` }}>
        <div style={{ fontFamily: sans, fontWeight: 700, fontSize: 22, color: C.terra }}>Escalated to you</div>
        <div style={{ fontFamily: sans, fontSize: 25, color: "#4d514b", marginTop: 6, lineHeight: 1.3 }}>Sarah Johnson, dental cleaning. Nobody has replied in 5 minutes.</div>
      </div>
    </AbsoluteFill>
  );
};

// ------------------------------------------------------------------ scene 5: the owner sees it
const Stat: React.FC<{ at: number; f: number; value: number; unit: string; label: string; colour?: string }> = ({ at, f, value, unit, label, colour }) => {
  const p = prog(f, at, at + 22);
  const n = Math.round(value * interpolate(f, [at, at + 50], [0, 1], { ...clamp, easing: Easing.out(Easing.cubic) }));
  return (
    <div style={{ background: "#fff", borderRadius: 24, padding: "36px 44px", width: 520, boxShadow: "0 2px 4px rgba(20,23,21,0.06), 0 30px 60px -28px rgba(20,23,21,0.45)", opacity: p, translate: `0px ${(1 - p) * 40}px` }}>
      <div style={{ fontFamily: sans, fontSize: 30, color: "#62655f" }}>{label}</div>
      <div style={{ fontFamily: display, fontWeight: 700, fontSize: 120, lineHeight: 1.1, letterSpacing: "-0.03em", color: colour ?? C.ink }}>
        {n}
        <span style={{ fontSize: 60, marginLeft: 6 }}>{unit}</span>
      </div>
    </div>
  );
};

const OwnerView: React.FC = () => {
  const f = useCurrentFrame();
  const a = prog(f, 4, 26);
  return (
    <AbsoluteFill style={{ backgroundColor: C.dark, padding: "0 120px", justifyContent: "center" }}>
      <div style={{ fontFamily: display, fontWeight: 700, fontSize: 96, lineHeight: 1.05, letterSpacing: "-0.028em", color: "#fff", opacity: a, translate: `0px ${(1 - a) * 24}px`, maxWidth: 1400 }}>
        See whether your team <span style={{ color: "#8fb09d" }}>is actually following up</span>
      </div>
      <div style={{ display: "flex", gap: 44, marginTop: 90 }}>
        <Stat f={f} at={30} value={76} unit="%" label="Within the deadline" colour={C.ok} />
        <Stat f={f} at={46} value={17} unit=" min" label="Median first contact" />
      </div>
    </AbsoluteFill>
  );
};

// ------------------------------------------------------------------ scene 6: the close
const Closing: React.FC = () => {
  const f = useCurrentFrame();
  const a = prog(f, 4, 28);
  const b = prog(f, 26, 50);
  return (
    <AbsoluteFill style={{ backgroundColor: C.paper, padding: "0 140px", justifyContent: "center" }}>
      <div style={{ fontFamily: display, fontWeight: 700, fontSize: 132, lineHeight: 1.04, letterSpacing: "-0.03em", color: C.ink, opacity: a, translate: `0px ${(1 - a) * 28}px`, maxWidth: 1500 }}>
        See your own enquiries on the clock
      </div>
      <div style={{ marginTop: 70, display: "flex", alignItems: "center", gap: 50, opacity: b, translate: `0px ${(1 - b) * 20}px` }}>
        <div style={{ background: C.brand, color: "#fff", fontFamily: sans, fontWeight: 600, fontSize: 40, padding: "26px 54px", borderRadius: 16 }}>Book a walkthrough</div>
        <Img src={staticFile("logo.png")} style={{ width: 300 }} />
      </div>
    </AbsoluteFill>
  );
};

export const MyComposition: React.FC = () => {
  return (
    <AbsoluteFill style={{ backgroundColor: C.paper }}>
      <Sequence from={0} durationInFrames={120} name="The claim"><Title /></Sequence>
      <Sequence from={120} durationInFrames={570} name="One enquiry"><Story /></Sequence>
      <Sequence from={690} durationInFrames={150} name="The owner's view"><OwnerView /></Sequence>
      <Sequence from={840} durationInFrames={120} name="Closing"><Closing /></Sequence>
    </AbsoluteFill>
  );
};

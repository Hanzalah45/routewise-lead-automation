import React from "react";
import { Composition } from "remotion";
import { MyComposition } from "./Composition";
import { PortalTour, tourDuration } from "./Tour";

// 1920x1080, 30 fps. "Walkthrough" is the short story; "PortalTour" shows the real portal screens.
export const RemotionRoot: React.FC = () => {
  return (
    <>
      <Composition id="Walkthrough" component={MyComposition} durationInFrames={960} fps={30} width={1920} height={1080} />
      <Composition id="PortalTour" component={PortalTour} durationInFrames={tourDuration()} fps={30} width={1920} height={1080} />
    </>
  );
};

import React from "react";
import { Composition } from "remotion";
import { MyComposition } from "./Composition";

// 1920x1080, 30 fps, 32 seconds
export const RemotionRoot: React.FC = () => {
  return (
    <Composition
      id="Walkthrough"
      component={MyComposition}
      durationInFrames={960}
      fps={30}
      width={1920}
      height={1080}
    />
  );
};

// Zapier workflow "Auricity: video sab platforms par".
// Trigger: Webhooks by Zapier, Catch Hook. The website sends one finished video;
// each platform is its own step, and the result of each goes back to the website.
// Connections (accounts of Auricity, never anyone else's): facebook, instagram, youtube, google.
import { defineDurable } from "@zapier/zapier-durable";
import { createZapierSdk } from "@zapier/zapier-sdk";
import { z } from "zod";

const sdk = createZapierSdk();
const s = z.string().nullable().optional();
const Input = z.object({
  job_id: s, platforms: s, video_url: s, google_video_url: s, title: s, caption: s, summary: s, link: s,
  facebook_page_id: s, instagram_id: s, google_location: s, callback_url: s, callback_token: s,
}).loose();

type Result = { ok: boolean; url: string; error: string };
const good = (url: unknown): Result => ({ ok: true, url: typeof url === "string" ? url : "", error: "" });
const bad = (e: unknown): Result => ({ ok: false, url: "", error: String((e as any)?.message ?? e).slice(0, 250) });

const workflow = defineDurable({
  name: "auricity-social-publish",
  inputSchema: Input,
  run: async (ctx, raw) => {
    const d = Input.parse(raw);
    const want = (d.platforms ?? "").split(",").map((x) => x.trim()).filter(Boolean);
    const video = d.video_url ?? "";
    const results: Record<string, Result> = {};
    if (!video.startsWith("https://") || !d.callback_url) return { skipped: true, reason: "not a video from the website" };

    if (want.includes("facebook")) {
      try {
        if (!d.facebook_page_id) throw new Error("Facebook Page ID website settings mein nahi hai");
        const r: any = await ctx.step("post-facebook-video", async () =>
          sdk.runAction({ appKey: "FacebookV2CLIAPI", actionType: "write", actionKey: "page_video", connection: "facebook",
            inputs: { page: d.facebook_page_id, title: d.title ?? "", source: video, description: d.caption ?? "" } }));
        const v = r.data?.[0] ?? {};
        results.facebook = good(v.permalink_url?.startsWith?.("http") ? v.permalink_url : v.id ? `https://www.facebook.com/watch/?v=${v.id}` : "");
      } catch (e) { results.facebook = bad(e); }
    }
    if (want.includes("instagram")) {
      try {
        if (!d.instagram_id) throw new Error("Instagram account ID website settings mein nahi hai");
        const r: any = await ctx.step("post-instagram-reel", async () =>
          sdk.runAction({ appKey: "InstagramBusinessCLIAPI", actionType: "write", actionKey: "publish_video", connection: "instagram",
            inputs: { instagramPageId: d.instagram_id, video, caption: d.caption ?? "" } }));
        results.instagram = good(r.data?.[0]?.permalink);
      } catch (e) { results.instagram = bad(e); }
    }
    if (want.includes("youtube")) {
      try {
        const r: any = await ctx.step("upload-youtube-short", async () =>
          sdk.runAction({ appKey: "YouTubeV4CLIAPI", actionType: "write", actionKey: "upload_video", connection: "youtube",
            inputs: { title: (d.title ?? "Auricity").slice(0, 95), description: d.caption ?? "", video, privacy_status: "public", made_for_kids: "false" } }));
        const id = r.data?.[0]?.id;
        results.youtube = good(id ? `https://youtube.com/shorts/${id}` : "");
      } catch (e) { results.youtube = bad(e); }
    }
    if (want.includes("google")) {
      // The film goes into the profile's videos; a post with the text and link goes with it.
      try {
        const loc = d.google_location ?? "";
        if (!/^accounts\/[^/]+\/locations\/[^/]+$/.test(loc)) throw new Error("Google location website settings mein nahi hai");
        await ctx.step("add-google-profile-video", async () =>
          sdk.runAction({ appKey: "GoogleMyBusinessCLIAPI", actionType: "write", actionKey: "_zap_raw_request", connection: "google",
            inputs: { fail_on_errors: "true", method: "POST", url: `https://mybusiness.googleapis.com/v4/${loc}/media`, headers: { "Content-Type": "application/json" },
              body: JSON.stringify({ mediaFormat: "VIDEO", locationAssociation: { category: "ADDITIONAL" }, sourceUrl: d.google_video_url || video }) } }));
        await ctx.step("create-google-post", async () =>
          sdk.runAction({ appKey: "GoogleMyBusinessCLIAPI", actionType: "write", actionKey: "create_post", connection: "google",
            inputs: { location: loc, topic_type: "STANDARD", post_summary: (d.summary || d.title || "Auricity").slice(0, 1450) } }));
        results.google = good("");
      } catch (e) { results.google = bad(e); }
    }

    await ctx.step("report-to-website", async () =>
      sdk.runAction({ appKey: "WebHookCLIAPI", actionType: "write", actionKey: "post",
        inputs: { url: d.callback_url, payload_type: "json", unflatten: "no", extract_variables: "no", data: { job_id: d.job_id ?? "", token: d.callback_token ?? "", results: JSON.stringify(results) } } }));
    return { results };
  },
});
export default workflow;

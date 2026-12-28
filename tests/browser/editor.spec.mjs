import { test, expect, hotspot, moreInfo } from "./strict.mjs";

/** One hotspot's part of the edit screen, by its place in the list. */
const area = (page, index) =>
  page.locator("#_da_hotspots_repeat > .cmb-repeatable-grouping").nth(index);
const titleBar = (row) => row.locator(".cmb-group-title");
const field = (row, name) => row.locator(`[name$="[${name}]"]`);

const openArea = async (page, index) => {
  await titleBar(area(page, index)).click();
  await expect(area(page, index).locator(".leaflet-image-layer")).toBeVisible();
  return area(page, index);
};

const save = async (page) => {
  await page.locator("#publish").click();
  await expect(page.locator("#message.updated")).toBeVisible();
  // The message shows before the scripts below it have run, and a click then does nothing.
  await page.waitForLoadState();
};

/** Where a point of the 800 by 600 picture is on the screen now. */
const onPicture = async (row) => {
  const picture = row.locator(".leaflet-image-layer");
  await picture.scrollIntoViewIfNeeded();
  const box = await picture.boundingBox();
  return (x, y) => [
    box.x + (x * box.width) / 800,
    box.y + (y * box.height) / 600,
  ];
};
const drag = async (page, from, to) => {
  await page.mouse.move(...from);
  await page.mouse.down();
  // Leaflet uses the first few pixels to tell a drag from a click.
  await page.mouse.move(from[0] + 2, from[1] + 2);
  await page.mouse.move(...to, { steps: 5 });
  // The browser hands a move over on the next frame, and Leaflet draws it on the one after.
  await page.evaluate(
    () =>
      new Promise((done) =>
        requestAnimationFrame(() => requestAnimationFrame(done)),
      ),
  );
  await page.mouse.up();
};

/** Coordinates as stored, each within a few pixels of the wanted ones. */
const expectNear = (stored, wanted) => {
  const numbers = String(stored).split(",").map(Number);
  expect(numbers, `coordinates ${stored}`).toHaveLength(wanted.length);
  numbers.forEach((number, i) =>
    expect(
      Math.abs(number - wanted[i]),
      `coordinates ${stored}, wanted ${wanted}`,
    ).toBeLessThanOrEqual(6),
  );
};

const oneArea = (change = {}) => ({
  meta: {
    _da_hotspots: [
      {
        title: "Attic",
        description: "<p>Dusty.</p>",
        coordinates: "",
        shape: "",
        action: "",
        ...change,
      },
    ],
  },
});

const SHAPES = {
  polygon: {
    draw: async (page, at) => {
      const corners = page.locator(".leaflet-editing-icon");
      for (const [done, point] of [
        [1, [200, 200]],
        [2, [400, 200]],
        [3, [300, 400]],
        // The first corner again closes the shape.
        [0, [200, 200]],
      ]) {
        // The tool ignores a click that comes too soon after the last one.
        await expect(async () => {
          await page.mouse.click(...at(...point));
          await expect(corners).toHaveCount(done, { timeout: 200 });
        }).toPass();
      }
    },
    stored: [200, 200, 400, 200, 300, 400],
  },
  rectangle: {
    draw: (page, at) => drag(page, at(200, 200), at(400, 350)),
    stored: [200, 350, 200, 200, 400, 200, 400, 350],
  },
  circle: {
    draw: (page, at) => drag(page, at(400, 300), at(500, 300)),
    stored: [400, 300, 100],
  },
};
for (const [shape, { draw, stored }] of Object.entries(SHAPES)) {
  test(`an owner draws a ${shape}, and visitors can open it`, async ({
    page,
    site,
    openAsAdmin,
  }) => {
    const image = await site.image(oneArea());
    await openAsAdmin(image.edit);
    const row = await openArea(page, 0);
    await row.locator(`.leaflet-draw-draw-${shape}`).click();
    await draw(page, await onPicture(row));
    await expect(row.locator("path.leaflet-interactive")).toHaveCount(1);
    await save(page);

    const [saved] = (await site.meta(image.id))._da_hotspots;
    expect(saved.shape).toBe(shape);
    expectNear(saved.coordinates, stored);
    expect(saved.title).toBe("Attic");

    // Opened again, the shape is still on the picture.
    await expect(
      (await openArea(page, 0)).locator("path.leaflet-interactive"),
    ).toHaveCount(1);

    await page.goto((await site.page()).bare);
    await hotspot(page, "Attic").click();
    await expect(moreInfo(page)).toContainText("Dusty.");
  });
}

const CHANGES = {
  // The handle in the middle moves it.
  rectangle: {
    from: [300, 250],
    to: [500, 350],
    stored: [400, 400, 400, 300, 600, 300, 600, 400],
  },
  // Each corner has a handle of its own.
  polygon: {
    from: [200, 200],
    to: [150, 120],
    stored: [150, 120, 200, 300, 400, 300, 400, 200],
  },
};
for (const [shape, { from, to, stored }] of Object.entries(CHANGES)) {
  test(`an owner changes a ${shape} that is there already`, async ({
    page,
    site,
    openAsAdmin,
  }) => {
    const image = await site.image(
      oneArea({ shape, coordinates: "200,200,200,300,400,300,400,200" }),
    );
    await openAsAdmin(image.edit);
    const row = await openArea(page, 0);
    const at = await onPicture(row);
    await page.mouse.click(...at(300, 250));
    await expect(row.locator(".leaflet-draw-edit-edit")).toHaveClass(
      /leaflet-draw-toolbar-button-enabled/,
    );
    await drag(page, at(...from), at(...to));
    await row.getByRole("link", { name: "Save" }).click();
    await save(page);
    expectNear((await site.meta(image.id))._da_hotspots[0].coordinates, stored);
  });
}

test("an owner moves a hotspot, then deletes its shape", async ({
  page,
  site,
  openAsAdmin,
}) => {
  const image = await site.image(
    oneArea({ shape: "circle", coordinates: "300,300,80" }),
  );
  await openAsAdmin(image.edit);
  let row = await openArea(page, 0);
  const at = await onPicture(row);
  // A click on the shape starts the move, as the tools do.
  await page.mouse.click(...at(300, 300));
  await expect(row.locator(".leaflet-draw-edit-edit")).toHaveClass(
    /leaflet-draw-toolbar-button-enabled/,
  );
  await drag(page, at(300, 300), at(500, 350));
  await row.getByRole("link", { name: "Save" }).click();
  await save(page);
  expectNear(
    (await site.meta(image.id))._da_hotspots[0].coordinates,
    [500, 350, 80],
  );

  row = await openArea(page, 0);
  await row.locator(".leaflet-draw-edit-remove").click();
  await row.getByRole("link", { name: "Clear All" }).click();
  await expect(field(row, "coordinates")).toHaveValue("");
  await expect(row.locator(".leaflet-draw-draw-circle")).toBeVisible();
  await save(page);
  const [{ title, coordinates }] = (await site.meta(image.id))._da_hotspots;
  expect([title, coordinates ?? ""]).toEqual(["Attic", ""]);
});

/** What an owner typed or drew in an area. WordPress stores a paragraph without its tags. */
const kept = ({ description = "", ...area }) => ({
  ...Object.fromEntries(Object.entries(area).filter(([, value]) => value)),
  description: description.replace(/<\/?p>/g, ""),
});

test("an owner adds an area, names it and removes another", async ({
  page,
  site,
  openAsAdmin,
}) => {
  const image = await site.image();
  const before = await site.meta(image.id);
  await openAsAdmin(image.edit);
  await page.getByRole("button", { name: "Add Another Area" }).click();
  const added = area(page, 4);
  await field(added, "title").fill("Cellar");
  await field(added, "title").press("End");
  await expect(titleBar(added)).toHaveText("Cellar");
  await expect(added.locator(".leaflet-image-layer")).toBeVisible();

  await openArea(page, 1);
  page.once("dialog", (question) => question.accept());
  await area(page, 1).getByRole("button", { name: "Remove Area" }).click();
  await expect(titleBar(area(page, 1))).toHaveText("Fountain");
  await save(page);
  const stored = (await site.meta(image.id))._da_hotspots;
  expect(stored[3].title).toBe("Cellar");
  const [kitchen, , fountain, tickets] = before._da_hotspots;
  expect(stored.slice(0, 3).map(kept)).toEqual(
    [kitchen, fountain, tickets].map(kept),
  );
});

test("an image takes more than fifty areas", async ({
  page,
  site,
  openAsAdmin,
}) => {
  const spots = Array.from({ length: 50 }, (_, i) => ({
    title: `Room ${i + 1}`,
    description: "",
    shape: "circle",
    coordinates: "50,50,20",
    action: "",
  }));
  const image = await site.image({ meta: { _da_hotspots: spots } });
  await openAsAdmin(image.edit);
  await page.getByRole("button", { name: "Add Another Area" }).click();
  await field(area(page, 50), "title").fill("Room 51");
  await save(page);
  const stored = (await site.meta(image.id))._da_hotspots;
  expect(stored.map(({ title }) => title)).toEqual(
    Array.from({ length: 51 }, (_, i) => `Room ${i + 1}`),
  );
});

test("the action decides which fields an area shows", async ({
  page,
  site,
  openAsAdmin,
}) => {
  const image = await site.image();
  await openAsAdmin(image.edit);
  const row = await openArea(page, 0);
  await expect(field(row, "detail_image")).toBeVisible();
  await expect(field(row, "action-url-url")).toBeHidden();

  await field(row, "action").selectOption("url");
  await expect(field(row, "detail_image")).toBeHidden();
  await expect(row.locator(".wp-editor-wrap")).toBeHidden();
  await field(row, "action-url-url").fill("https://example.com/shop");
  await field(row, "action-url-open-in-window").check();
  await save(page);
  expect((await site.meta(image.id))._da_hotspots[0]).toMatchObject({
    action: "url",
    "action-url-url": "https://example.com/shop",
    "action-url-open-in-window": "on",
    title: "Kitchen",
  });
});

test("a color scheme and a slider change what they say, and nothing else", async ({
  page,
  site,
  openAsAdmin,
}) => {
  const image = await site.image();
  const before = await site.meta(image.id);
  await openAsAdmin(image.edit);
  page.once("dialog", (question) => question.accept());
  await page.locator("#da-theme-pack-select").selectOption("dark");
  await expect(page.locator("#_da_map_background_color")).toHaveValue(
    "#000000",
  );
  const slider = page.locator("#_da_map_highlight_opacity");
  await slider.fill("0.51");
  await expect(
    slider.locator("xpath=..").locator(".opacity-percentage-value"),
  ).toHaveText("50");
  await save(page);

  const after = await site.meta(image.id);
  expect(after._da_map_background_color).toBe("#000000");
  expect(after._da_map_highlight_opacity).toBe("0.51");
  expect(after._da_hotspots.map(kept)).toEqual(before._da_hotspots.map(kept));
  expect(after._da_map_more_info).toBe(before._da_map_more_info);
});

const visualText = (row) =>
  row.frameLocator("iframe[id$=_description_ifr]").locator("body");

test("a hotspot keeps its text in the editor when dragged, saved and opened again", async ({
  page,
  site,
  openAsAdmin,
}) => {
  const image = await site.image();
  await openAsAdmin(image.edit);
  await expect(visualText(area(page, 2))).toHaveText("Built in 1901.");

  await titleBar(area(page, 2)).scrollIntoViewIfNeeded();
  const from = await titleBar(area(page, 2)).boundingBox();
  const to = await titleBar(area(page, 1)).boundingBox();
  await drag(page, [from.x + 60, from.y + 10], [to.x + 60, to.y - 4]);
  const fountain = area(page, 1);
  await expect(titleBar(fountain)).toHaveText("Fountain");
  await expect(visualText(fountain)).toHaveText("Built in 1901.");

  await openArea(page, 1);
  // The space under the text puts the cursor at its end.
  await visualText(fountain).click();
  await visualText(fountain).pressSequentially(" Still running.");
  await save(page);
  const stored = (await site.meta(image.id))._da_hotspots;
  expect(stored.map(({ title }) => title)).toEqual([
    "Kitchen",
    "Fountain",
    "Garden",
    "Tickets",
  ]);
  expect(stored[1].description).toContain("Built in 1901. Still running.");
  expect(stored[2].description).toContain("Open in summer.");
});

test("a shaky click opens an area instead of dragging it", async ({
  page,
  site,
  openAsAdmin,
}) => {
  await openAsAdmin((await site.image()).edit);
  await titleBar(area(page, 1)).scrollIntoViewIfNeeded();
  const bar = await titleBar(area(page, 1)).boundingBox();
  await drag(page, [bar.x + 60, bar.y + 10], [bar.x + 62, bar.y + 11]);
  await expect(area(page, 1)).not.toHaveClass(/closed/);
  await expect(area(page, 1).locator(".leaflet-image-layer")).toBeVisible();
});

test("a new picture shows at once and hotspots draw on it", async ({
  page,
  site,
  openAsAdmin,
}) => {
  const image = await site.image();
  await openAsAdmin(image.edit);
  const before = await page
    .locator("#current-uploaded-image img")
    .getAttribute("src");
  const chosen = page.waitForEvent("filechooser");
  await page.locator("#plupload-browse-button").click();
  await (
    await chosen
  ).setFiles({
    name: "new-picture.png",
    mimeType: "image/png",
    // One white pixel.
    buffer: Buffer.from(
      "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8/5+hHgAHggJ/PchI7wAAAABJRU5ErkJggg==",
      "base64",
    ),
  });
  const picture = page.locator("#current-uploaded-image img");
  await expect(picture).toHaveAttribute("src", /new-picture/);
  expect(before).not.toContain("new-picture");
  await expect(picture).toBeVisible();
  await expect(
    (await openArea(page, 0)).locator(".leaflet-image-layer"),
  ).toHaveAttribute("src", /new-picture/);
});

test("a picture from the media library replaces the old one", async ({
  page,
  site,
  openAsAdmin,
}) => {
  const other = await site.meta((await site.image()).id);
  const image = await site.image();
  await openAsAdmin(image.edit);
  const picture = page.locator("#current-uploaded-image img");
  const before = await picture.getAttribute("src");
  await page.locator("#dgd_library_button").click();
  await page.getByRole("tab", { name: "Media Library" }).click();
  await page.locator(`.attachments [data-id="${other._thumbnail_id}"]`).click();
  await page.locator(".media-toolbar .media-button-select").click();
  await expect(picture).not.toHaveAttribute("src", before);
  await expect(picture).toBeVisible();
});

/** The block, which newer versions of WordPress draw in a frame of its own. */
const blockIn = async (page) => {
  const ours = '[data-type="draw-attention/image"]';
  const frame = 'iframe[name="editor-canvas"]';
  await expect(page.locator(`${frame}, ${ours}`).first()).toBeVisible();
  const framed = (await page.locator(frame).count()) > 0;
  return (framed ? page.frameLocator(frame) : page).locator(ours);
};

test("the block shows the image in the editor and saves", async ({
  page,
  site,
  openAsAdmin,
}) => {
  await site.image();
  const { id, url } = await site.page("<!-- wp:draw-attention/image /-->");
  await openAsAdmin(`/wp-admin/post.php?post=${id}&action=edit`);
  const expectTheBlock = async () => {
    const block = await blockIn(page);
    await expect(block.locator("img.hotspots-image")).toBeVisible();
    await expect(block).not.toContainText(/unexpected|invalid/i);
  };
  await expectTheBlock();

  await page.evaluate(() => {
    // WordPress greets a new user with a tour, which covers the buttons.
    window.wp.data
      .dispatch("core/preferences")
      .set("core/edit-post", "welcomeGuide", false);
    window.wp.data.dispatch("core/editor").editPost({ title: "Find us" });
  });
  await page.getByRole("button", { name: /^(Save|Update)$/ }).click();
  await expect(page.locator(".components-snackbar")).toContainText(
    "Page updated",
  );
  await page.reload();
  await expectTheBlock();
  await page.goto(url);
  await hotspot(page, "Kitchen").click();
  await expect(moreInfo(page)).toContainText("bread");
});

test("a checked box keeps its tick while it has focus", async ({
  page,
  site,
  openAsAdmin,
}) => {
  await openAsAdmin((await site.image()).edit);
  const row = await openArea(page, 3);
  const box = field(row, "action-url-open-in-window");
  const colors = () =>
    box.evaluate((input) => {
      const { backgroundColor } = getComputedStyle(input);
      return {
        box: backgroundColor,
        tick: getComputedStyle(input, "::before").content,
      };
    });
  await box.check();
  await page.locator("#title").focus();
  const resting = await colors();
  await box.focus();
  expect(await colors(), "the look of a focused, checked box").toEqual(resting);
});

test("our styles leave other screens and other plugins' windows alone", async ({
  page,
  site,
  openAsAdmin,
}) => {
  await openAsAdmin((await site.image()).edit);
  await expect(page.locator("#delete-action")).toBeHidden();
  const look = await page.evaluate(() => {
    const theirs = document.createElement("div");
    theirs.className = "modal";
    document.body.append(theirs);
    const { position, display, zIndex } = getComputedStyle(theirs);
    return { position, display, zIndex };
  });
  expect(look, "another plugin's .modal on our screen").toEqual({
    position: "static",
    display: "block",
    zIndex: "auto",
  });
  // Any other post's screen has the same trash link, without our name on its body.
  await page
    .locator("body")
    .evaluate((body) => body.classList.remove("post-type-da_image"));
  await expect(page.locator("#delete-action")).toBeVisible();
});

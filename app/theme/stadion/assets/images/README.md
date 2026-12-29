# Warrior artwork

**Artist:** Ishan Vidyarathna. All ten portraits are his work, and the site credits him.

**Permission:** the site owner reports having permission to use the artwork. Record who gave it and when:

- Given by:
- Date:

## Files

Each warrior has two square WebP files in `warriors/`:

| File             | Size    | Used for                                    |
| ---------------- | ------- | ------------------------------------------- |
| `{name}.webp`    | 1200 px | hero, banners, side figures, profile pop-up |
| `{name}-sm.webp` | 640 px  | cards and tiles                             |

Names: `nandimitra`, `suranimala`, `mahasona`, `gotaimbara`, `theraputtabhaya`, `bharana`,
`velusumana`, `khanjadeva`, `phussadeva`, `labhiyavasabha`.

The theme crops and fades the pictures with CSS. The profile pop-up shows each one in full,
with the artist's signature. If you replace `velusumana`, the hero outline in
`template-parts/hero.php` must be redrawn, or set a featured image on the front page instead.

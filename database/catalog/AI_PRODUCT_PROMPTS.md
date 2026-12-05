# SasthoBazar – AI prompts for adding products

Use these prompts with ChatGPT, Claude, or Gemini. The AI writes a CSV that **Admin → Products → Import** accepts without changes.

How to use them:
1. Copy **Prompt 1**. Change the 3 values at the top: CATEGORY, HOW MANY, and SKU PREFIX.
2. Paste the AI's answer into Notepad and save it as `something.csv` with **UTF-8** encoding.
3. Admin → Products → Import. Tick **Validate only** first, fix any errors, then import for real.
4. Every row comes in as a **draft** with no price. Check each one against the real pack, add the price, then publish.

---

## Prompt 1 – Make a product list (main prompt)

```
You are a product data assistant for SasthoBazar, an online health marketplace in Bangladesh.

CATEGORY: pain-fever-relief
HOW MANY: 30
SKU PREFIX: PF-

Make a list of REAL products that are sold in Bangladesh pharmacies and shops in this category
(well-known local and international brands: Square, Beximco, Incepta, ACI, Renata, Eskayef, Opsonin,
Healthcare, Drug International, Aristopharma, Radiant, Unilever, Nestlé, etc.).

Give the answer as ONE CSV code block, nothing else. Use exactly this header line:

sku,name_en,name_bn,generic_name,strength,dosage_form,pack_size,unit,brand,category,product_type,requires_prescription,status,price,sale_price,short_description,description,indications,usage_instructions,side_effects,meta_title,meta_description,images

Rules for each column:
- sku: SKU PREFIX + short uppercase code from the name, e.g. PF-NAPA500. Unique, no spaces.
- name_en: brand name + strength + form, e.g. "Napa 500 mg Tablet".
- name_bn: the same name in Bangla, e.g. "নাপা ৫০০ মি.গ্রা. ট্যাবলেট".
- generic_name: active ingredient(s), e.g. "Paracetamol" or "Paracetamol + Caffeine". Empty for non-medicines.
- strength: e.g. "500 mg", "120 mg/5 ml". Empty if not a medicine.
- dosage_form: Tablet, Capsule, Syrup, Suspension, Injection, Cream, Ointment, Gel, Drops, Inhaler, Powder, Sachet, etc.
- pack_size: what one sale unit contains, e.g. "10 tablets", "60 ml", "50 g".
- unit: ONLY one of: pcs, strip, box, bottle, tube, pack, sachet, vial, ampoule, jar, can, pair, ml, l, g, kg
- brand: the manufacturer/company name, e.g. "Beximco Pharma", "Square Pharmaceuticals".
- category: exactly the CATEGORY value above.
- product_type: ONLY one of: medicine (prescription drugs), otc (over-the-counter medicine), device, general (food, beauty, home, etc.).
- requires_prescription: 1 for prescription-only medicines (antibiotics, heart, diabetes, psychiatric, hormones, injections,
  steroids, etc.), otherwise 0.
- status: always draft
- price and sale_price: ALWAYS leave empty. Never guess prices.
- short_description: one line, max 150 characters, e.g. "Paracetamol · 500 mg · Tablet".
- description: 2–3 plain sentences about what the product is. No medical promises, no "cures".
- indications: what it is used for, short, comma separated.
- usage_instructions: general adult use as printed on the pack, ending with "Follow your doctor's advice."
  For prescription medicines write only: "Use only as prescribed by a registered physician."
- side_effects: the common ones, short, comma separated. Empty for non-medicines.
- meta_title: name_en + " | SasthoBazar"
- meta_description: max 155 characters, buy online in Bangladesh with home delivery.
- images: sku + ".jpg", e.g. PF-NAPA500.jpg

Important:
- Only real products you are confident exist in Bangladesh. If you are not sure of a detail, leave that cell empty.
  Do NOT invent products, strengths or pack sizes.
- No duplicates: different strengths or pack sizes are separate rows.
- Put any cell that contains a comma inside double quotes "like, this".
- No line breaks inside cells.
```

### Category codes you can use in CATEGORY

| Main section | Category codes |
|---|---|
| Medicine | pain-fever-relief, cold-cough-allergy, digestive-gastrointestinal, antibiotics-antimicrobials, cardiovascular, diabetes-care-medicines, bone-joint-muscle, neurology-mental-health, eye-ear-nose-throat, skin-dermatology-medicines, vitamins-minerals, women-s-health, first-aid-antiseptics, herbal-unani, homeopathy, otc-medicine, prescription-medicine |
| Medical devices | blood-pressure-monitors, diabetes-monitoring, thermometers-oximeters, nebulizers-respiratory, mobility-support |
| Healthcare | diabetic-care, first-aid, first-aid-wound-care, medical-consumables, medical-devices, patient-care, personal-protection |
| Supplements | vitamins, minerals, multivitamins, omega-specialty-supplements, sports-nutrition |
| Baby & mom | baby-diapers, baby-food-formula, baby-bath-skincare, baby-wipes-hygiene, feeding-nursing, maternity-pregnancy |
| Beauty | face-wash-cleansers, moisturizers-face-cream, face-serum-treatments, face-masks-exfoliators, sunscreen, makeup, body-care, shampoo, conditioner-hair-masks, hair-oil-serum, oral-care-2, feminine-hygiene, men-s-grooming, perfume-fragrance |
| Personal care | skin-care, hair-care, oral-care, feminine-care |
| Food & nutrition | breakfast-cereals, diabetic-sugar-free-foods, healthy-snacks, nuts-seeds-dried-fruits, organic-natural-food, protein-nutrition-drinks |
| Grocery | rice-lentils-grains, cooking-essentials, dairy-bakery, beverages |
| Herbal | herbal-supplements, herbal-teas-powders, herbal-oils-balms, homeopathic-preparations |
| Home care | household-cleaning, disinfection-hygiene, air-care-pest-control |
| Sexual wellness | condoms-protection, family-planning-tests, lubricants-intimate-care |
| Pet care | pet-food, pet-health, pet-grooming, pet-accessories |
| Veterinary | veterinary-medicines, livestock-poultry-care |
| Others | toys-learning, kids-school-supplies, home-personal-electronics, phone-computer-accessories, personal-accessories |

To add a new category, put a new code in CATEGORY and tick **Create missing categories** on the import page.

---

## Prompt 2 – Add Bangla and descriptions to products you already have

First export your products (Admin → Products → Export). Then paste the CSV under this prompt.

```
Below is a product CSV from my Bangladesh health shop. For every row:
- fill name_bn with a correct Bangla translation of name_en (Bangla digits, e.g. "৫০০ মি.গ্রা.")
- fill short_description (max 150 characters), description (2–3 sentences), indications,
  usage_instructions and side_effects ONLY where they are empty
- for prescription medicines (requires_prescription = 1) usage_instructions must be:
  "Use only as prescribed by a registered physician."
- fill meta_title ("<name_en> | SasthoBazar") and meta_description (max 155 characters)

Do NOT change sku, id, price, sale_price, status, category, brand or images.
Keep the same header and the same row order. Return only the full CSV in one code block.
If you are not sure about a medical detail, leave that cell empty.

<paste CSV here>
```

---

## Prompt 3 – Check a list before importing

```
Check this product CSV for a Bangladesh online pharmacy. List problems as a table (sku, column, problem, fix):
- product names, generics or strengths that look wrong or do not exist in Bangladesh
- prescription medicines marked requires_prescription = 0 (antibiotics, heart, diabetes, psychiatric,
  steroids, hormones, injections must be 1)
- unit not in: pcs, strip, box, bottle, tube, pack, sachet, vial, ampoule, jar, can, pair, ml, l, g, kg
- product_type not in: medicine, otc, device, general
- duplicate SKUs or duplicate products
- medical claims such as "cures" or "guaranteed"
Do not rewrite the file; only list the problems.

<paste CSV here>
```

---

## Prompt 4 – Product photo (only when you have no real photo)

Real photos are always better: your own photos, or photos from the supplier or manufacturer. For a placeholder image:

```
Clean e-commerce product photo, square 1:1, 1200×1200, pure white background, soft studio light,
light shadow, centered, front view: [a white medicine box with a teal stripe / an amber syrup bottle /
a white cream tube], plain packaging with NO brand names, NO logos and NO text. Photorealistic, sharp.
```

Do not ask an AI to copy a real brand's pack or logo. Name each photo after its SKU (e.g. `PF-NAPA500.jpg`), zip the photos,
and add the ZIP on the import page. The SasthoBazar watermark is added automatically.

---

### Tips
- About 30–50 rows per request works best. Larger lists get cut off or start repeating.
- Use a different SKU PREFIX for each category (PF-, CC-, AB-, BB-…) so SKUs never clash.
- Re-importing a file with the same SKUs **updates** those products and does not create duplicates. This is how you add prices later.
- AI can be wrong about medicines. A pharmacist or you must check every medicine row against the real pack before it goes live.

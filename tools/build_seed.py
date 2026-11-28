#!/usr/bin/env python3
"""
build_seed.py - generates the demo catalogue, placeholder images and demo order history.

Run from the project root:   python3 tools/build_seed.py

Writes:
  seed/002_demo_catalogue.sql        extra cuisines, restaurants and dishes
  seed/003_demo_orders.sql           SYNTHETIC customers + orders (for demonstrating recommendations)
  seed/003_demo_orders_remove.sql    deletes the synthetic customers + orders again
  admin/Res_img/ph_rest_*.svg        placeholder restaurant logos
  admin/Res_img/dishes/ph_*.svg      placeholder dish pictures

Everything is deterministic (fixed random seed), so re-running gives identical files.
Plain ASCII only: the project's tables use the latin1 character set.

IMPORTANT: the images are generated placeholders, not photographs. Replace them with your own
photos (upload through the admin panel, or overwrite the file named in dishes.img).
"""
import math
import os
import random
import re
from xml.sax.saxutils import escape

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), ".."))

# --------------------------------------------------------------------------------------
# 1. Catalogue
# --------------------------------------------------------------------------------------
# dish tuple: (title, slogan, description, price, veg, dish_category, emoji)
# dish_category is one of: Starters, Main Course, Sides, Desserts, Drinks

CUISINES = {  # c_id -> (name)
    20: "Pizza", 21: "Burgers", 22: "Biryani", 23: "South Indian", 24: "Chinese", 25: "Desserts & Drinks",
}

RESTAURANTS = [
    dict(rs_id=100, c_id=20, title="Slice of Napoli", email="hello@sliceofnapoli.example", phone="9000000100",
         url="www.sliceofnapoli.example", o_hr="11am", c_hr="11pm", o_days="mon-sun",
         address="Opp. Vesu Garden, Vesu, Surat", colors=("#c1121f", "#fb8500"), emoji="\U0001F355"),
    dict(rs_id=101, c_id=21, title="Burger Barn", email="hello@burgerbarn.example", phone="9000000101",
         url="www.burgerbarn.example", o_hr="10am", c_hr="12am", o_days="mon-sun",
         address="Near City Light Circle, City Light, Surat", colors=("#7f4f24", "#e09f3e"), emoji="\U0001F354"),
    dict(rs_id=102, c_id=22, title="Biryani Junction", email="hello@biryanijunction.example", phone="9000000102",
         url="www.biryanijunction.example", o_hr="12pm", c_hr="11pm", o_days="mon-sun",
         address="Piplod Main Road, Piplod, Surat", colors=("#9d4800", "#f4a261"), emoji="\U0001F35B"),
    dict(rs_id=103, c_id=23, title="Dosa Corner", email="hello@dosacorner.example", phone="9000000103",
         url="www.dosacorner.example", o_hr="7am", c_hr="10pm", o_days="mon-sun",
         address="Athwa Gate Road, Athwa, Surat", colors=("#386641", "#a7c957"), emoji="\U0001F95E"),
    dict(rs_id=104, c_id=24, title="Dragon Wok", email="hello@dragonwok.example", phone="9000000104",
         url="www.dragonwok.example", o_hr="12pm", c_hr="11pm", o_days="mon-sun",
         address="Near VR Mall, Dumas Road, Surat", colors=("#9b2226", "#ee9b00"), emoji="\U0001F35C"),
    dict(rs_id=105, c_id=25, title="Sweet Tooth & Sips", email="hello@sweettooth.example", phone="9000000105",
         url="www.sweettooth.example", o_hr="11am", c_hr="12am", o_days="mon-sun",
         address="Rander Road, Adajan, Surat", colors=("#b5179e", "#f72585"), emoji="\U0001F370"),
]

# Existing restaurants from the original dump (we only add dishes + metadata to them)
EXISTING_RESTAURANT_COLORS = {54: ("#d62828", "#f77f00"), 55: ("#6a040f", "#e85d04")}

PIZZA, BURGER, BIRYANI, DOSA, WOK, SWEET = 100, 101, 102, 103, 104, 105
MAGGI, TIKKA = 54, 55

E = {  # emoji shortcuts
    "pizza": "\U0001F355", "bread": "\U0001F956", "cake": "\U0001F370", "cola": "\U0001F964", "burger": "\U0001F354",
    "fries": "\U0001F35F", "shake": "\U0001F95B", "coffee": "☕", "nugget": "\U0001F357", "rings": "\U0001F9C5",
    "rice": "\U0001F35B", "egg": "\U0001F95A", "bowl": "\U0001F962", "sweet": "\U0001F36E", "dosa": "\U0001F95E",
    "idli": "\U0001F35A", "noodle": "\U0001F35C", "fried": "\U0001F35A", "roll": "\U0001F32F", "soup": "\U0001F372",
    "tea": "\U0001F375", "cup": "\U0001F9C1", "ice": "\U0001F368", "lassi": "\U0001F95B", "lime": "\U0001F34B",
    "naan": "\U0001FAD3", "dal": "\U0001F372", "tikka": "\U0001F362", "maggi": "\U0001F35C", "chicken": "\U0001F357",
}

DISHES = {
    PIZZA: [
        ("Margherita Pizza", "Classic tomato, mozzarella, basil", "Hand-stretched base with San Marzano style tomato sauce, fresh mozzarella and basil.", 199, 1, "Main Course", E["pizza"]),
        ("Farmhouse Pizza", "Loaded with garden vegetables", "Capsicum, onion, mushroom, sweet corn and olives over a double layer of cheese.", 299, 1, "Main Course", E["pizza"]),
        ("Paneer Tikka Pizza", "Tandoori paneer, onion, capsicum", "Tandoori-marinated paneer cubes with onion and capsicum on a spicy tikka sauce.", 329, 1, "Main Course", E["pizza"]),
        ("Pepperoni Pizza", "Spicy pepperoni and mozzarella", "Thin sliced pepperoni, mozzarella and a touch of oregano.", 349, 0, "Main Course", E["pizza"]),
        ("BBQ Chicken Pizza", "Smoky BBQ sauce with chicken", "Grilled chicken, onion and smoky barbecue sauce with extra cheese.", 369, 0, "Main Course", E["pizza"]),
        ("Garlic Bread", "Toasted with garlic butter", "Crisp baguette slices brushed with garlic butter and herbs.", 119, 1, "Sides", E["bread"]),
        ("Cheesy Garlic Bread", "Garlic bread with melted cheese", "Our garlic bread topped with a generous layer of molten mozzarella.", 149, 1, "Sides", E["bread"]),
        ("Choco Lava Cake", "Warm cake with a molten centre", "Individual chocolate cake with a gooey chocolate centre.", 99, 1, "Desserts", E["cake"]),
        ("Coca-Cola 500ml", "Chilled soft drink", "500 ml chilled bottle.", 60, 1, "Drinks", E["cola"]),
    ],
    BURGER: [
        ("Aloo Tikki Burger", "Crispy potato patty classic", "Spiced potato patty, lettuce, onion and tangy sauce in a toasted bun.", 99, 1, "Main Course", E["burger"]),
        ("Veg Cheese Burger", "Veg patty with cheese slice", "Crumb-fried vegetable patty with a cheese slice and house mayo.", 129, 1, "Main Course", E["burger"]),
        ("Crispy Chicken Burger", "Fried chicken fillet", "Crunchy chicken fillet, lettuce and spicy mayo in a sesame bun.", 169, 0, "Main Course", E["burger"]),
        ("Double Patty Chicken Burger", "Two patties, double cheese", "Two grilled chicken patties, double cheese and smoky sauce.", 219, 0, "Main Course", E["burger"]),
        ("Chicken Nuggets (6 pcs)", "Golden crunchy bites", "Six crispy chicken nuggets with a dip.", 149, 0, "Starters", E["nugget"]),
        ("French Fries", "Salted and crispy", "Classic skin-on fries, lightly salted.", 89, 1, "Sides", E["fries"]),
        ("Peri Peri Fries", "Fries with peri peri seasoning", "Crispy fries tossed in spicy peri peri seasoning.", 109, 1, "Sides", E["fries"]),
        ("Onion Rings", "Battered and fried", "Thick onion rings in a crunchy golden batter.", 99, 1, "Sides", E["rings"]),
        ("Chocolate Thick Shake", "Cold, thick, chocolatey", "Thick milkshake blended with chocolate ice cream.", 129, 1, "Drinks", E["shake"]),
        ("Barn Cold Coffee", "Iced coffee with ice cream", "Cold coffee blended with a scoop of vanilla ice cream.", 119, 1, "Drinks", E["coffee"]),
    ],
    BIRYANI: [
        ("Veg Dum Biryani", "Slow cooked with vegetables", "Basmati rice and vegetables sealed and cooked on dum with whole spices.", 219, 1, "Main Course", E["rice"]),
        ("Paneer Biryani", "Paneer in fragrant rice", "Marinated paneer layered with saffron basmati rice.", 259, 1, "Main Course", E["rice"]),
        ("Chicken Dum Biryani", "Hyderabadi style", "Bone-in chicken marinated overnight and slow cooked with basmati rice.", 289, 0, "Main Course", E["rice"]),
        ("Mutton Biryani", "Tender mutton, rich masala", "Tender mutton pieces cooked with aromatic rice and spices.", 359, 0, "Main Course", E["rice"]),
        ("Egg Biryani", "Boiled eggs in spiced rice", "Spiced basmati rice layered with masala-coated boiled eggs.", 199, 0, "Main Course", E["egg"]),
        ("Chicken 65", "Spicy fried chicken starter", "Crisp fried chicken tossed with curry leaves and chillies.", 179, 0, "Starters", E["nugget"]),
        ("Boondi Raita", "Cooling yogurt with boondi", "Whisked curd with crunchy boondi and roasted cumin.", 49, 1, "Sides", E["bowl"]),
        ("Mirchi Ka Salan", "Tangy chilli peanut gravy", "Traditional Hyderabadi chilli gravy with peanuts and sesame.", 79, 1, "Sides", E["bowl"]),
        ("Gulab Jamun (2 pcs)", "Soft milk dumplings in syrup", "Two warm gulab jamuns in cardamom sugar syrup.", 69, 1, "Desserts", E["sweet"]),
        ("Double Ka Meetha", "Hyderabadi bread pudding", "Fried bread soaked in saffron milk and topped with nuts.", 89, 1, "Desserts", E["sweet"]),
        ("Masala Chaas", "Spiced buttermilk", "Chilled buttermilk with cumin, mint and coriander.", 39, 1, "Drinks", E["lassi"]),
    ],
    DOSA: [
        ("Masala Dosa", "Crisp dosa with potato masala", "Golden crisp rice crepe filled with spiced potato masala.", 99, 1, "Main Course", E["dosa"]),
        ("Plain Dosa", "Thin and crispy", "Thin crisp dosa served with chutneys and sambar.", 79, 1, "Main Course", E["dosa"]),
        ("Mysore Masala Dosa", "With red chutney", "Dosa spread with spicy red chutney and potato masala.", 119, 1, "Main Course", E["dosa"]),
        ("Onion Uttapam", "Thick pancake with onion", "Soft rice pancake topped with onion, tomato and chilli.", 99, 1, "Main Course", E["dosa"]),
        ("Idli Sambar (3 pcs)", "Steamed rice cakes", "Three soft idlis with sambar and coconut chutney.", 69, 1, "Starters", E["idli"]),
        ("Medu Vada (2 pcs)", "Crispy lentil doughnuts", "Two crispy urad dal vadas with sambar and chutney.", 69, 1, "Starters", E["idli"]),
        ("Ven Pongal", "Peppery rice and lentil comfort food", "Creamy rice and moong dal cooked with pepper, cumin and ghee.", 89, 1, "Main Course", E["bowl"]),
        ("Filter Coffee", "Strong South Indian coffee", "Decoction coffee with frothy hot milk.", 39, 1, "Drinks", E["coffee"]),
        ("Rava Kesari", "Semolina sweet", "Warm semolina sweet with saffron, ghee and cashews.", 59, 1, "Desserts", E["sweet"]),
    ],
    WOK: [
        ("Veg Hakka Noodles", "Wok tossed with vegetables", "Thin noodles tossed on high flame with crunchy vegetables.", 159, 1, "Main Course", E["noodle"]),
        ("Chicken Hakka Noodles", "Wok tossed with chicken", "Noodles tossed with shredded chicken, egg and spring onion.", 189, 0, "Main Course", E["noodle"]),
        ("Veg Fried Rice", "Garlic flavoured fried rice", "Long grain rice stir fried with vegetables and soy.", 149, 1, "Main Course", E["fried"]),
        ("Chicken Fried Rice", "Fried rice with chicken and egg", "Fried rice with chicken, egg and spring onion.", 179, 0, "Main Course", E["fried"]),
        ("Veg Manchurian Gravy", "Crispy balls in spicy gravy", "Vegetable dumplings in a garlicky soy-chilli gravy.", 169, 1, "Main Course", E["bowl"]),
        ("Chilli Chicken", "Indo-Chinese classic", "Crisp chicken tossed with capsicum, onion and chilli sauce.", 219, 0, "Starters", E["nugget"]),
        ("Veg Spring Rolls (4 pcs)", "Crispy golden rolls", "Four crisp rolls stuffed with cabbage, carrot and noodles.", 129, 1, "Starters", E["roll"]),
        ("Veg Hot & Sour Soup", "Peppery and tangy", "Classic hot and sour soup with mushrooms and vegetables.", 99, 1, "Starters", E["soup"]),
        ("Sweet Corn Soup", "Mild and creamy", "Silky sweet corn soup with vegetables.", 89, 1, "Starters", E["soup"]),
        ("Lemon Iced Tea", "Cooling and refreshing", "Black tea with lemon, served over ice.", 79, 1, "Drinks", E["tea"]),
    ],
    SWEET: [
        ("Chocolate Brownie", "Fudgy with walnuts", "Dense chocolate brownie with walnut pieces.", 99, 1, "Desserts", E["cake"]),
        ("Red Velvet Cupcake", "With cream cheese frosting", "Soft red velvet cupcake with cream cheese frosting.", 89, 1, "Desserts", E["cup"]),
        ("Cheesecake Slice", "Baked blueberry cheesecake", "Creamy baked cheesecake with blueberry compote.", 169, 1, "Desserts", E["cake"]),
        ("Ice Cream Sundae", "Three scoops, chocolate sauce", "Three scoops of ice cream with chocolate sauce and nuts.", 129, 1, "Desserts", E["ice"]),
        ("Rasmalai (2 pcs)", "Soft paneer in saffron milk", "Two soft rasmalai discs in chilled cardamom milk.", 109, 1, "Desserts", E["sweet"]),
        ("Oreo Milkshake", "Blended with cookies", "Thick milkshake blended with Oreo cookies and ice cream.", 149, 1, "Drinks", E["shake"]),
        ("Mango Lassi", "Chilled mango yogurt drink", "Thick yogurt blended with Alphonso mango pulp.", 99, 1, "Drinks", E["lassi"]),
        ("Sweet Tooth Cold Coffee", "Creamy cold coffee", "Rich cold coffee topped with chocolate drizzle.", 119, 1, "Drinks", E["coffee"]),
        ("Fresh Lime Soda", "Sweet, salted or mixed", "Fresh lime with soda, your choice of sweet or salted.", 69, 1, "Drinks", E["lime"]),
    ],
    MAGGI: [  # extra dishes for the existing restaurant
        ("Egg Maggi", "Maggi with scrambled egg", "Masala Maggi cooked with scrambled egg and spring onion.", 90, 0, "Main Course", E["maggi"]),
        ("Peri Peri Maggi Fries", "Crunchy maggi fries", "Crispy fries with peri peri seasoning, Maggi-hotspot style.", 80, 1, "Sides", E["fries"]),
        ("Hotspot Cold Coffee", "Chilled and frothy", "Frothy cold coffee served in a tall glass.", 89, 1, "Drinks", E["coffee"]),
        ("Masala Chai", "Cutting chai", "Hot ginger-cardamom tea.", 25, 1, "Drinks", E["tea"]),
    ],
    TIKKA: [
        ("Paneer Malai Tikka", "Creamy marinated paneer", "Paneer marinated in cream, cashew and cardamom, grilled in the tandoor.", 180, 1, "Starters", E["tikka"]),
        ("Tandoori Chicken (Half)", "Smoky and juicy", "Half chicken marinated in spices and curd, roasted in the tandoor.", 260, 0, "Main Course", E["chicken"]),
        ("Dal Makhani", "Slow cooked black lentils", "Black lentils simmered overnight with butter and cream.", 189, 1, "Main Course", E["dal"]),
        ("Butter Naan", "Soft, buttery tandoori bread", "Leavened tandoori bread brushed with butter.", 45, 1, "Sides", E["naan"]),
        ("Tandoori Roti", "Whole wheat from the tandoor", "Whole wheat flatbread baked in the tandoor.", 25, 1, "Sides", E["naan"]),
        ("Mint Lassi", "Sweet yogurt with mint", "Chilled sweet lassi with fresh mint.", 70, 1, "Drinks", E["lassi"]),
        ("Gajar Halwa", "Warm carrot pudding", "Slow cooked carrot halwa with khoya and nuts.", 90, 1, "Desserts", E["sweet"]),
    ],
}

# Metadata for the six dishes that already exist in the original dump (ids 18-23)
EXISTING_DISH_META = {
    18: ("Masala Maggi with Indian spices, the house favourite.", 1, "Main Course", E["maggi"]),
    19: ("Maggi cooked with processed cheese and masala.", 1, "Main Course", E["maggi"]),
    20: ("Classic masala Maggi.", 1, "Main Course", E["maggi"]),
    21: ("Maggi with colourful vegetables.", 1, "Main Course", E["maggi"]),
    22: ("Soft paneer cubes marinated in spices and grilled.", 1, "Starters", E["tikka"]),
    23: ("Juicy chicken pieces marinated in spices and grilled.", 0, "Starters", E["tikka"]),
}

FIRST_NEW_DISH_ID = 100
CATEGORY_TINT = {  # gradient colours for dish placeholders, by dish category
    "Starters": ("#e76f51", "#f4a261"), "Main Course": ("#d00000", "#ff9e00"), "Sides": ("#588157", "#a3b18a"),
    "Desserts": ("#9d4edd", "#ff8fab"), "Drinks": ("#0077b6", "#48cae4"),
}


def q(value):
    """Quote a python value for a SQL literal (ASCII only)."""
    if value is None:
        return "NULL"
    if isinstance(value, (int, float)):
        return str(value)
    s = str(value)
    s.encode("ascii")  # raises if a non-ASCII character slipped in
    return "'" + s.replace("\\", "\\\\").replace("'", "''") + "'"


def slug(text):
    return re.sub(r"[^a-z0-9]+", "-", text.lower()).strip("-")


def svg(title, emoji, colors, subtitle=""):
    c1, c2 = colors
    t = escape(title)
    sub = '<text x="320" y="398" font-size="22" font-family="Arial,Helvetica,sans-serif" fill="#ffffffcc" text-anchor="middle">%s</text>' % escape(subtitle) if subtitle else ""
    return f'''<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" width="640" height="420" viewBox="0 0 640 420" role="img" aria-label="{t}">
<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="{c1}"/><stop offset="1" stop-color="{c2}"/></linearGradient></defs>
<rect width="640" height="420" fill="url(#g)"/>
<circle cx="320" cy="168" r="112" fill="#ffffff" fill-opacity=".22"/>
<text x="320" y="218" font-size="128" text-anchor="middle">{emoji}</text>
<text x="320" y="352" font-size="32" font-weight="bold" font-family="Arial,Helvetica,sans-serif" fill="#ffffff" text-anchor="middle">{t}</text>
{sub}
</svg>
'''


def write(path, content):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, "w", encoding="utf-8", newline="\n") as fh:
        fh.write(content)


def main():
    # ---------------- build the dish list with stable ids ----------------
    dish_rows = []  # dict per dish
    next_id = FIRST_NEW_DISH_ID
    titles_seen = set()
    for rs_id, items in DISHES.items():
        for (title, slogan, desc, price, veg, cat, emoji) in items:
            assert title not in titles_seen, "duplicate dish title (needed unique for legacy back-fill): " + title
            titles_seen.add(title)
            assert cat in CATEGORY_TINT, cat
            assert len(slogan) < 222
            rest_colors = {r["rs_id"]: r["colors"] for r in RESTAURANTS}
            rest_colors.update(EXISTING_RESTAURANT_COLORS)
            dish_rows.append(dict(d_id=next_id, rs_id=rs_id, title=title, slogan=slogan, desc=desc, price=price,
                                  veg=veg, cat=cat, emoji=emoji, img="ph_%s.svg" % slug(title)))
            next_id += 1

    # ---------------- images ----------------
    for r in RESTAURANTS:
        write(os.path.join(ROOT, "admin/Res_img/ph_rest_%s.svg" % slug(r["title"])), svg(r["title"], r["emoji"], r["colors"], CUISINES[r["c_id"]]))
    for d in dish_rows:
        write(os.path.join(ROOT, "admin/Res_img/dishes", d["img"]), svg(d["title"], d["emoji"], CATEGORY_TINT[d["cat"]], d["cat"]))

    # ---------------- seed/002_demo_catalogue.sql ----------------
    out = ["-- 002_demo_catalogue.sql  (generated by tools/build_seed.py - do not edit by hand)",
           "-- Adds 6 cuisines, 6 demo restaurants and %d demo dishes, and fills in the new product fields" % len(dish_rows),
           "-- (description, dish_category, is_veg) for the dishes that already exist in online_rest.sql.",
           "-- Demo ids start at 100 so they cannot collide with your own rows. Requires 001_schema first.",
           "-- Pictures are generated placeholders (admin/Res_img/**/ph_*.svg) - replace with real photos.",
           "SET NAMES latin1;", "START TRANSACTION;", ""]
    out.append("INSERT INTO `res_category` (`c_id`, `c_name`) VALUES")
    out.append(",\n".join("(%d, %s)" % (cid, q(name)) for cid, name in CUISINES.items()) + ";\n")
    out.append("INSERT INTO `restaurant` (`rs_id`, `c_id`, `title`, `email`, `phone`, `url`, `o_hr`, `c_hr`, `o_days`, `address`, `image`) VALUES")
    out.append(",\n".join("(%d, %d, %s, %s, %s, %s, %s, %s, %s, %s, %s)" % (
        r["rs_id"], r["c_id"], q(r["title"]), q(r["email"]), q(r["phone"]), q(r["url"]), q(r["o_hr"]), q(r["c_hr"]),
        q(r["o_days"]), q(r["address"]), q("ph_rest_%s.svg" % slug(r["title"]))) for r in RESTAURANTS) + ";\n")
    out.append("INSERT INTO `dishes` (`d_id`, `rs_id`, `title`, `slogan`, `description`, `dish_category`, `is_veg`, `price`, `img`) VALUES")
    out.append(",\n".join("(%d, %d, %s, %s, %s, %s, %d, %s, %s)" % (
        d["d_id"], d["rs_id"], q(d["title"]), q(d["slogan"]), q(d["desc"]), q(d["cat"]), d["veg"],
        "%.2f" % d["price"], q(d["img"])) for d in dish_rows) + ";\n")
    out.append("-- product fields for the dishes that were already in the original database")
    for d_id, (desc, veg, cat, _emoji) in EXISTING_DISH_META.items():
        out.append("UPDATE `dishes` SET `description` = %s, `is_veg` = %d, `dish_category` = %s WHERE `d_id` = %d AND `description` IS NULL;" % (q(desc), veg, q(cat), d_id))
    out += ["", "COMMIT;", ""]
    write(os.path.join(ROOT, "seed/002_demo_catalogue.sql"), "\n".join(out))

    # ---------------- demo orders ----------------
    rng = random.Random(20261121)
    by_rest = {}
    for d in dish_rows:
        by_rest.setdefault(d["rs_id"], []).append(d)
    by_title = {d["title"]: d for d in dish_rows}

    def T(*names):
        return [by_title[n] for n in names]

    # Planted buying habits. Each slot = (candidate dishes, probability the slot appears in a basket)
    # Slot 0 is always the main item. These are *synthetic* patterns, used only to demonstrate the recommender.
    HABITS = {
        PIZZA: [(T("Margherita Pizza", "Farmhouse Pizza", "Paneer Tikka Pizza", "Pepperoni Pizza", "BBQ Chicken Pizza"), 1.0),
                (T("Garlic Bread", "Cheesy Garlic Bread"), 0.60), (T("Coca-Cola 500ml"), 0.55), (T("Choco Lava Cake"), 0.25)],
        BURGER: [(T("Aloo Tikki Burger", "Veg Cheese Burger", "Crispy Chicken Burger", "Double Patty Chicken Burger"), 1.0),
                 (T("French Fries", "Peri Peri Fries"), 0.65), (T("Chocolate Thick Shake", "Barn Cold Coffee"), 0.40), (T("Onion Rings", "Chicken Nuggets (6 pcs)"), 0.20)],
        BIRYANI: [(T("Veg Dum Biryani", "Paneer Biryani", "Chicken Dum Biryani", "Mutton Biryani", "Egg Biryani"), 1.0),
                  (T("Boondi Raita"), 0.62), (T("Mirchi Ka Salan"), 0.30), (T("Gulab Jamun (2 pcs)", "Double Ka Meetha"), 0.35), (T("Masala Chaas"), 0.20)],
        DOSA: [(T("Masala Dosa", "Plain Dosa", "Mysore Masala Dosa", "Onion Uttapam", "Ven Pongal"), 1.0),
               (T("Filter Coffee"), 0.55), (T("Medu Vada (2 pcs)", "Idli Sambar (3 pcs)"), 0.35), (T("Rava Kesari"), 0.12)],
        WOK: [(T("Veg Hakka Noodles", "Chicken Hakka Noodles", "Veg Fried Rice", "Chicken Fried Rice"), 1.0),
              (T("Veg Manchurian Gravy", "Chilli Chicken"), 0.50), (T("Veg Hot & Sour Soup", "Sweet Corn Soup"), 0.28), (T("Veg Spring Rolls (4 pcs)"), 0.25), (T("Lemon Iced Tea"), 0.20)],
        SWEET: [(T("Chocolate Brownie", "Red Velvet Cupcake", "Cheesecake Slice", "Rasmalai (2 pcs)"), 1.0),
                (T("Oreo Milkshake", "Mango Lassi", "Sweet Tooth Cold Coffee"), 0.55), (T("Ice Cream Sundae"), 0.25)],
        MAGGI: [(T("Egg Maggi"), 0.25), (T("Hotspot Cold Coffee", "Masala Chai"), 0.45), (T("Peri Peri Maggi Fries"), 0.30)],
        TIKKA: [(T("Paneer Malai Tikka", "Tandoori Chicken (Half)", "Dal Makhani"), 1.0),
                (T("Butter Naan", "Tandoori Roti"), 0.70), (T("Mint Lassi"), 0.30), (T("Gajar Halwa"), 0.15)],
    }
    # Maggi / Tikka mains already exist in the original dump (ids 18-23) - give them a main slot too
    MAGGI_MAINS = [{"d_id": 18, "title": "Lala Maggi", "price": 80, "veg": 1}, {"d_id": 19, "title": "Cheese Maggi", "price": 100, "veg": 1},
                   {"d_id": 20, "title": "Masala Maggi", "price": 70, "veg": 1}, {"d_id": 21, "title": "Veg Maggi", "price": 60, "veg": 1}]
    TIKKA_MAINS = [{"d_id": 22, "title": "Paneer Tikka", "price": 160, "veg": 1}, {"d_id": 23, "title": "Chicken Tikka", "price": 200, "veg": 0}]
    HABITS[MAGGI] = [(MAGGI_MAINS, 1.0)] + HABITS[MAGGI]
    HABITS[TIKKA] = [(TIKKA_MAINS + HABITS[TIKKA][0][0], 1.0)] + HABITS[TIKKA][1:]

    N_USERS = 70
    rest_ids = list(HABITS.keys())
    users, orders = [], []
    order_no = 0
    for ui in range(1, N_USERS + 1):
        uid = 1000 + ui
        vegetarian = rng.random() < 0.45
        favourites = rng.sample(rest_ids, 2)
        users.append((uid, "demo_%02d" % ui, "Demo", "User%02d" % ui, "demo%02d@example.com" % ui))
        n_orders = min(12, 1 + int(rng.expovariate(1 / 3.6)))
        for _ in range(n_orders):
            rs = favourites[0] if rng.random() < 0.65 else (favourites[1] if rng.random() < 0.8 else rng.choice(rest_ids))
            basket = []
            for si, (cands, prob) in enumerate(HABITS[rs]):
                if rng.random() > prob:
                    continue
                pool = [c for c in cands if (not vegetarian) or c["veg"]]  # vegetarians never get non-veg items
                if not pool:
                    continue
                pick = rng.choice(pool)
                basket.append(pick)
            if not basket:
                continue
            order_no += 1
            ref = "DEMO-%04d" % order_no
            days = min(89, int(rng.expovariate(1 / 22)))
            hours = rng.randint(0, 23)
            roll = rng.random()
            status = "closed" if roll < 0.86 else ("rejected" if roll < 0.93 else ("in process" if roll < 0.96 else None))
            if days == 0 and status == "closed":
                status = None
            for item in basket:
                qty = 1 if rng.random() < 0.82 else 2
                orders.append((uid, item["d_id"], item["title"], qty, item["price"], status, days, hours, ref))

    out = ["-- 003_demo_orders.sql  (generated by tools/build_seed.py)",
           "-- *** SYNTHETIC DEMO DATA ***  %d fake customers (username demo_NN) and %d order lines in %d orders." % (len(users), len(orders), order_no),
           "-- They exist only so the recommendation features have history to learn from.",
           "-- The demo customers cannot log in (their password is not a valid hash).",
           "-- Remove everything again with seed/003_demo_orders_remove.sql.",
           "-- Requires 001_schema and 002_demo_catalogue first.",
           "SET NAMES latin1;", "START TRANSACTION;", "",
           "INSERT INTO `users` (`u_id`, `username`, `f_name`, `l_name`, `email`, `phone`, `password`, `address`) VALUES"]
    out.append(",\n".join("(%d, %s, %s, %s, %s, '0000000000', 'DEMO-NO-LOGIN', 'Demo address, Surat')" % (u[0], q(u[1]), q(u[2]), q(u[3]), q(u[4])) for u in users) + ";\n")
    out.append("INSERT INTO `users_orders` (`u_id`, `d_id`, `order_ref`, `title`, `quantity`, `price`, `status`, `date`) VALUES")
    rows = []
    for (uid, d_id, title, qty, price, status, days, hours, ref) in orders:
        rows.append("(%d, %d, %s, %s, %d, %s, %s, DATE_SUB(NOW(), INTERVAL %d HOUR))" % (
            uid, d_id, q(ref), q(title), qty, "%.2f" % price, q(status), days * 24 + hours))
    out.append(",\n".join(rows) + ";\n")
    out += ["COMMIT;", ""]
    write(os.path.join(ROOT, "seed/003_demo_orders.sql"), "\n".join(out))
    write(os.path.join(ROOT, "seed/003_demo_orders_remove.sql"),
          "-- Removes the synthetic demo customers and orders created by 003_demo_orders.sql.\n"
          "-- Real customers and orders are not touched (demo rows are identified by order_ref 'DEMO-%' and username 'demo\\_%').\n"
          "START TRANSACTION;\n"
          "DELETE FROM `users_orders` WHERE `order_ref` LIKE 'DEMO-%';\n"
          "DELETE FROM `users` WHERE `username` LIKE 'demo\\_%' AND `password` = 'DEMO-NO-LOGIN';\n"
          "COMMIT;\n")

    print("restaurants:", len(RESTAURANTS), "| new dishes:", len(dish_rows), "| demo users:", len(users),
          "| demo orders:", order_no, "| order lines:", len(orders))


if __name__ == "__main__":
    main()

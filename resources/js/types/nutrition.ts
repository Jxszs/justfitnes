export const nutrientNames = {
    calories: 'Energía',
    protein: 'Proteínas',
    carbs: 'Carbohidratos',
    fat: 'Grasas',
} as const;
export const nutrients = ['calories', 'protein', 'carbs', 'fat'] as const;
export const mealNames = {
    breakfast: 'Desayuno',
    lunch: 'Almuerzo',
    dinner: 'Cena',
    snack: 'Snacks',
    other: 'Otras comidas',
} as const;
export const bases = {
    '100g': '100 g',
    '100ml': '100 ml',
    serving: 'Porción',
} as const;

export type Basis = keyof typeof bases;
export type Meal = keyof typeof mealNames;
export type Nutrient = (typeof nutrients)[number];
export type Values = Record<Nutrient, number>;
export type Targets = Record<Nutrient | 'water', number | null>;
export type Food = {
    id: number;
    name: string;
    basis: Basis;
    archived: boolean;
    nutrients: Values;
};
export type Entry = {
    id: number;
    foodId: number | null;
    name: string;
    basis: Basis;
    meal: Meal;
    quantity: number;
    nutrients: Values;
};
export type Drink = { id: number; milliliters: number };
export const quantityUnits: Record<Basis, string> = {
    '100g': 'g',
    '100ml': 'ml',
    serving: 'porción(es)',
};
export const units: Record<Nutrient | 'water', string> = {
    calories: 'kcal',
    protein: 'g',
    carbs: 'g',
    fat: 'g',
    water: 'ml',
};
export const formatAmount = (value: number) =>
    value.toLocaleString('es-CL', { maximumFractionDigits: 3 });

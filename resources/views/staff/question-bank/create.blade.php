@section('title', 'Add Question Category')
<x-staff-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <h2 class="font-heading font-semibold text-xl text-foreground leading-tight">
                {{ __('Add Question Category') }}
            </h2>
            <a href="{{ route('question-bank.index') }}" class="btn-secondary text-sm px-4 py-2 self-start sm:self-auto">&larr; Back to Question Bank</a>
        </div>
    </x-slot>

    <div class="py-4 sm:py-8">
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="bg-white overflow-hidden shadow-sm rounded-2xl sm:rounded-3xl border border-border"
                 x-data="questionCategoryForm()">
                <div class="p-4 sm:p-8 bg-white">
                    <form method="POST" action="{{ route('question-bank.store') }}" data-confirm="save" data-confirm-title="Confirm Category">
                        @csrf
                        
                        <p class="text-xs text-foreground/50 mb-4">
                            <span class="text-destructive font-bold" aria-hidden="true">*</span> Required field
                        </p>

                        <!-- Category Settings -->
                        <div class="mb-8 pb-8 border-b border-border">
                            <h3 class="text-lg font-heading font-medium text-foreground mb-4">Category Details</h3>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                                <div>
                                    <label for="name" class="block text-sm font-medium text-foreground/80 label-required">Category Code / Key</label>
                                    <input type="text" id="name" name="name" value="{{ old('name') }}" placeholder="e.g. dass21, erq, cat..." class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors" required>
                                    <span class="text-xs text-foreground/50 mt-1 block">Identifier code used for scoring and correlation rules</span>
                                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                                </div>

                                <div>
                                    <label for="display_name" class="block text-sm font-medium text-foreground/80">Official Full Name <span class="text-xs font-normal text-foreground/50">(Optional)</span></label>
                                    <input type="text" id="display_name" name="display_name" value="{{ old('display_name') }}" placeholder="e.g. Depression Anxiety Stress Scales (DASS-21)" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors">
                                    <span class="text-xs text-foreground/50 mt-1 block">Shown to staff and students everywhere in place of the code</span>
                                    <x-input-error :messages="$errors->get('display_name')" class="mt-2" />
                                </div>
                            </div>

                            <div class="mb-6">
                                <label class="block text-sm font-medium text-foreground/80 mb-1">Assign to Year Levels (Optional)</label>
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 mt-1">
                                    @foreach(['1st', '2nd', '3rd', '4th'] as $level)
                                        <label class="min-h-[44px] flex items-center gap-2 px-3 py-2 rounded-xl border border-border hover:bg-muted/30 cursor-pointer text-xs font-medium">
                                            <input type="checkbox" name="year_levels[]" value="{{ $level }}" {{ (is_array(old('year_levels')) && in_array($level, old('year_levels'))) || old('year_level', $defaultYearLevel) == $level ? 'checked' : '' }} class="rounded text-primary focus:ring-primary">
                                            <span>{{ $level }} Year</span>
                                        </label>
                                    @endforeach
                                </div>
                                <input type="hidden" name="year_level" value="{{ old('year_level', $defaultYearLevel) }}">
                                <span class="text-xs text-foreground/50 mt-1 block">Assign this category to one or multiple year levels</span>
                                <x-input-error :messages="$errors->get('year_levels')" class="mt-2" />
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                                <div>
                                    <label for="scale_type" class="block text-sm font-medium text-foreground/80 label-required">Scale Type</label>
                                    <select id="scale_type" name="scale_type" x-model="scaleType" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors" required>
                                        <option value="" disabled>Select a scale type...</option>
                                        <option value="numeric_scale">Numeric Scale</option>
                                        <option value="multiple_choice_unscored">Multiple Choice (Unscored)</option>
                                    </select>
                                    <span class="text-xs text-foreground/50 mt-1 block">Determines the options shown to students during the inventory</span>
                                    <x-input-error :messages="$errors->get('scale_type')" class="mt-2" />
                                </div>
                                
                                <template x-if="scaleType === 'numeric_scale'">
                                    <div class="col-span-1 md:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-4 sm:gap-6">
                                        <div>
                                            <label for="scale_min" class="block text-sm font-medium text-foreground/80 label-required">Scale Minimum</label>
                                            <input type="number" id="scale_min" name="scale_min" x-model.number="scaleMin" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors" required>
                                            <x-input-error :messages="$errors->get('scale_min')" class="mt-2" />
                                        </div>
                                        <div>
                                            <label for="scale_max" class="block text-sm font-medium text-foreground/80 label-required">Scale Maximum</label>
                                            <input type="number" id="scale_max" name="scale_max" x-model.number="scaleMax" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors" required>
                                            <x-input-error :messages="$errors->get('scale_max')" class="mt-2" />
                                        </div>
                                        
                                        <!-- Numeric Scale Labels -->
                                        <div class="sm:col-span-2 mt-2" x-show="scaleMin !== '' && scaleMax !== '' && scaleMax >= scaleMin" x-cloak>
                                            <label class="block text-sm font-medium text-foreground/80 mb-2">Scale Point Labels <span class="text-xs font-normal text-foreground/50">(Optional)</span></label>
                                            <p class="text-xs text-foreground/60 mb-4">Add optional text meaning to specific numeric points (e.g., 0 = "Never", 3 = "Always"). Leave blank to just show the number.</p>
                                            
                                            <div class="space-y-3 p-4 bg-muted/20 border border-border rounded-xl">
                                                <template x-for="i in (scaleMax - scaleMin + 1)" :key="scaleMin + i - 1">
                                                    <div class="flex items-center gap-3">
                                                        <div class="w-10 h-10 flex-shrink-0 bg-primary/10 text-primary font-semibold flex items-center justify-center rounded-lg border border-primary/20" x-text="scaleMin + i - 1"></div>
                                                        <input type="text" :name="'scale_labels[' + (scaleMin + i - 1) + ']'" x-model="scaleLabels[scaleMin + i - 1]" :placeholder="'Label for ' + (scaleMin + i - 1) + '...'" class="block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors">
                                                    </div>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                </template>

                                <template x-if="scaleType === 'multiple_choice_unscored'">
                                    <div>
                                        <label for="default_options" class="block text-sm font-medium text-foreground/80">Default Options <span class="text-xs font-normal text-foreground/50">(one per line, optional if every item has custom options)</span></label>
                                        <textarea id="default_options" name="default_options" x-model="defaultOptionsText" rows="3" placeholder="e.g.&#10;Never&#10;Sometimes&#10;Always" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors">{{ old('default_options') }}</textarea>
                                        <x-input-error :messages="$errors->get('default_options')" class="mt-2" />
                                    </div>
                                </template>
                                
                                <div>
                                    <label for="display_order" class="block text-sm font-medium text-foreground/80 label-required">Display Order</label>
                                    <input type="number" id="display_order" name="display_order" value="{{ old('display_order', 1) }}" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors" required>
                                    <x-input-error :messages="$errors->get('display_order')" class="mt-2" />
                                </div>
                            </div>

                            <div>
                                <label for="instructions" class="block text-sm font-medium text-foreground/80">Instructions for Students</label>
                                <textarea id="instructions" name="instructions" rows="8" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors text-base">{{ old('instructions') }}</textarea>
                                <x-input-error :messages="$errors->get('instructions')" class="mt-2" />
                            </div>
                        </div>

                        <!-- Tabs Navigation -->
                        <div class="flex space-x-4 mb-6 border-b border-border overflow-x-auto overflow-y-hidden">
                            <button type="button" @click="activeTab = 'items'" :class="activeTab === 'items' ? 'border-primary text-primary' : 'border-transparent text-foreground/60 hover:text-foreground hover:border-border'" class="min-h-[44px] py-2.5 px-4 border-b-2 font-medium text-sm transition-colors whitespace-nowrap">
                                Questions
                            </button>
                            <button type="button" @click="activeTab = 'subcats'" :class="activeTab === 'subcats' ? 'border-primary text-primary' : 'border-transparent text-foreground/60 hover:text-foreground hover:border-border'" class="min-h-[44px] py-2.5 px-4 border-b-2 font-medium text-sm transition-colors whitespace-nowrap">
                                Sub-Categories
                            </button>
                        </div>

                        <!-- Questions / Items -->
                        <div x-show="activeTab === 'items'">
                            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-4 gap-4">
                                <div>
                                    <h3 class="text-lg font-heading font-medium text-foreground">Question Items</h3>
                                    <template x-if="scaleType === 'multiple_choice_unscored'">
                                        <p class="text-xs font-medium text-foreground/60 mt-1">
                                            <span x-text="items.filter(i => i.useCustomOptions).length"></span> of <span x-text="items.length"></span> items use custom options
                                        </p>
                                    </template>
                                </div>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="showBulkAddModal = true" class="btn-outline text-sm px-3 py-1.5 flex items-center gap-1">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path></svg>
                                        Bulk Add
                                    </button>
                                    <button type="button" @click="addItem()" class="btn-secondary text-sm px-3 py-1.5 flex items-center gap-1">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                        Add Question
                                    </button>
                                </div>
                            </div>
                            
                            <div x-show="bulkAddSuccessMessage" x-transition x-cloak class="mb-4 p-3 bg-primary/10 text-primary-dark rounded-xl text-sm font-medium border border-primary/20 flex items-center gap-2">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                <span x-text="bulkAddSuccessMessage"></span>
                            </div>
                            
                            <x-input-error :messages="$errors->get('items')" class="mb-4" />

                            <div class="space-y-4">
                                <template x-for="(item, index) in items" :key="item.uid">
                                    <div class="bg-white p-5 rounded-2xl border border-primary/20 mb-4 shadow-sm relative group transition-all hover:shadow-md hover:border-primary/40">
                                        
                                        <!-- Single Row Grid for Item, Question, and Sub-Category -->
                                        <div class="grid grid-cols-1 md:grid-cols-12 gap-4 md:gap-6 items-start">
                                            
                                            <!-- ITEM # (2 columns) -->
                                            <div class="md:col-span-2">
                                                <div class="flex items-center gap-2 mb-1.5">
                                                    <button type="button" @click="removeItem(index)" class="text-foreground/50 hover:text-error transition-colors cursor-pointer" title="Remove question">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                                    </button>
                                                    <label :for="'items['+index+'][item_number]'" class="block text-xs font-semibold text-foreground/50 tracking-wider uppercase label-required">Item #</label>
                                                </div>
                                                <input type="number" x-model="item.item_number" :name="'items['+index+'][item_number]'" class="block w-full rounded-xl border-primary/20 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-20 transition-all text-sm py-2.5 px-3" required>
                                            </div>
                                            
                                            <!-- QUESTION / PROMPT (7 columns) -->
                                            <div class="md:col-span-7">
                                                <label :for="'items['+index+'][prompt]'" class="block text-xs font-semibold text-foreground/50 tracking-wider uppercase mb-1.5 label-required">Question / Prompt</label>
                                                <input type="text" x-model="item.prompt" :name="'items['+index+'][prompt]'" class="block w-full rounded-xl border-primary/20 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-20 transition-all text-sm py-2.5 px-3" required>
                                            </div>

                                            <!-- SUB-CATEGORY (3 columns) -->
                                            <div class="md:col-span-3">
                                                <label :for="'items['+index+'][question_subcategory_id]'" class="block text-xs font-semibold text-foreground/50 tracking-wider uppercase mb-1.5">Sub-Category</label>
                                                <select x-model="item.question_subcategory_id" :name="'items['+index+'][question_subcategory_id]'" class="block w-full rounded-xl border-primary/20 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-20 transition-all text-sm py-2.5 px-3 bg-white">
                                                    <option value="">None (Total Score)</option>
                                                    <template x-for="sub in subcategories" :key="sub.id || sub.temp_id">
                                                        <option :value="sub.id || sub.temp_id" x-text="sub.name"></option>
                                                    </template>
                                                </select>
                                            </div>

                                        </div>

                                        <!-- Answer Format Selector -->
                                        <div class="mt-4 pt-3 border-t border-border/60 flex flex-wrap items-center gap-3">
                                            <label :for="'items_' + index + '_response_type'" class="text-xs font-semibold text-foreground/60 uppercase tracking-wider">Answer Type</label>
                                            <select :id="'items_' + index + '_response_type'"
                                                    x-model="item.response_type"
                                                    @change="if (item.response_type === 'text') { item.useCustomOptions = false; item.options = ''; }"
                                                    :name="'items['+index+'][response_type]'"
                                                    class="rounded-lg border-border text-xs py-1.5 px-2.5 bg-white">
                                                <option value="default">Category Default (Options / Scale)</option>
                                                <option value="text">Textbox / Short Answer</option>
                                            </select>
                                            <span x-show="item.response_type === 'text'" x-cloak class="text-xs text-foreground/50">
                                                Students will see a free-text input box for this question.
                                            </span>
                                        </div>

                                        <!-- Per-Question Custom Options (Multiple Choice Only) -->
                                        <div x-show="scaleType === 'multiple_choice_unscored' && item.response_type !== 'text'" x-cloak class="mt-4 pt-3 border-t border-border/60">
                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                <label class="inline-flex items-center gap-2 text-xs font-medium text-foreground/80 cursor-pointer select-none">
                                                    <input type="checkbox"
                                                           x-model="item.useCustomOptions"
                                                           @change="if (!item.useCustomOptions) { item.options = ''; }"
                                                           class="rounded border-border text-primary focus:ring-primary">
                                                    <span>Use custom options for this question</span>
                                                </label>
                                                <span x-show="!item.useCustomOptions" class="text-xs text-foreground/50">
                                                    Inherits category Default Options
                                                </span>
                                            </div>
                                            <div x-show="item.useCustomOptions" x-cloak class="mt-2.5">
                                                <label :for="'items_' + index + '_options'" class="block text-xs font-semibold text-foreground/50 tracking-wider uppercase mb-1">
                                                    Custom Options <span class="font-normal normal-case text-foreground/50">(enter one option per line)</span>
                                                </label>
                                                <textarea :id="'items_' + index + '_options'"
                                                          x-model="item.options"
                                                          :name="'items['+index+'][options]'"
                                                          rows="3"
                                                          placeholder="e.g.&#10;Option A&#10;Option B&#10;Option C"
                                                          class="block w-full rounded-xl border-primary/20 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-20 transition-all text-sm py-2 px-3"></textarea>
                                            </div>
                                        </div>

                                        <!-- Conditional / Branching Logic -->
                                        <div class="mt-4 pt-3 border-t border-border/60">
                                            <input type="hidden" :name="'items['+index+'][is_conditional]'" :value="item.isConditional ? '1' : '0'">
                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                <label class="inline-flex items-center gap-2 text-xs font-medium text-foreground/80 cursor-pointer select-none">
                                                    <input type="checkbox"
                                                           x-model="item.isConditional"
                                                           @change="toggleConditional(item)"
                                                           class="rounded border-border text-primary focus:ring-primary">
                                                    <span>Conditional question (only show based on earlier answer)</span>
                                                </label>
                                                <span x-show="!item.isConditional" class="text-xs text-foreground/50">
                                                    Always shown to students
                                                </span>
                                            </div>

                                            <div x-show="item.isConditional" x-cloak class="mt-3 space-y-3">
                                                <template x-if="availableParentItems(item).length === 0">
                                                    <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                                                        No earlier questions are available in this category yet. A conditional question must reference an earlier question (lower Item #).
                                                    </p>
                                                </template>

                                                <template x-for="(group, gIdx) in item.conditionGroups" :key="gIdx">
                                                    <div class="space-y-2">
                                                        <div x-show="gIdx > 0" class="flex items-center gap-2 my-1">
                                                            <span class="px-2 py-0.5 text-[11px] font-bold uppercase tracking-wider rounded bg-amber-100 text-amber-800 border border-amber-200">OR</span>
                                                            <div class="flex-1 h-px bg-border/60"></div>
                                                        </div>

                                                        <div class="p-3 rounded-xl bg-muted/25 border border-border/70 space-y-2.5">
                                                            <div class="flex items-center justify-between gap-2">
                                                                <span class="text-[11px] font-semibold uppercase tracking-wider text-foreground/60">
                                                                    Condition Group <span x-text="gIdx + 1"></span> <span class="font-normal">(all rules in this group must match)</span>
                                                                </span>
                                                                <button type="button"
                                                                        x-show="item.conditionGroups.length > 1"
                                                                        @click="removeConditionGroup(item, gIdx)"
                                                                        class="text-xs text-destructive hover:underline">
                                                                    Remove Group
                                                                </button>
                                                            </div>

                                                            <template x-for="(rule, rIdx) in group.rules" :key="rIdx">
                                                                <div class="p-2.5 rounded-lg bg-white border border-border/70 space-y-2">
                                                                    <div x-show="rIdx > 0" class="text-[11px] font-bold uppercase tracking-wider text-primary">AND</div>
                                                                    <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                                                                        <div class="flex-1">
                                                                            <label class="block text-[11px] font-semibold text-foreground/60 uppercase mb-1">Show when question</label>
                                                                            <select x-model="rule.parent_item_number"
                                                                                    x-effect="$nextTick(() => { $el.value = String(rule.parent_item_number ?? ''); })"
                                                                                    :disabled="!item.isConditional"
                                                                                    @change="rule.trigger_values = []"
                                                                                    :name="'items['+index+'][condition_groups]['+gIdx+'][rules]['+rIdx+'][parent_item_number]'"
                                                                                    class="block w-full rounded-lg border-border text-xs py-2 px-2.5 bg-white">
                                                                                <option value="">Select earlier question...</option>
                                                                                <template x-for="parent in availableParentItems(item)" :key="parent.uid">
                                                                                    <option :value="String(parent.item_number)" :selected="String(parent.item_number) === String(rule.parent_item_number)" x-text="'Q' + parent.item_number + ': ' + (parent.prompt ? parent.prompt.slice(0, 60) : '(Untitled)')"></option>
                                                                                </template>
                                                                            </select>
                                                                        </div>
                                                                        <button type="button"
                                                                                x-show="group.rules.length > 1"
                                                                                @click="removeConditionRule(item, gIdx, rIdx)"
                                                                                class="self-end text-xs text-destructive hover:underline px-2 py-2">
                                                                            Remove
                                                                        </button>
                                                                    </div>

                                                                    <div x-show="rule.parent_item_number !== ''">
                                                                        <span class="block text-[11px] font-semibold text-foreground/60 uppercase mb-1">Matches any of these answers:</span>
                                                                        <div class="flex flex-wrap gap-2">
                                                                            <template x-for="opt in optionsForParent(rule.parent_item_number)" :key="opt">
                                                                                <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-border bg-muted/15 text-xs cursor-pointer hover:bg-muted/30">
                                                                                    <input type="checkbox"
                                                                                           :value="opt"
                                                                                           :disabled="!item.isConditional"
                                                                                           x-model="rule.trigger_values"
                                                                                           :name="'items['+index+'][condition_groups]['+gIdx+'][rules]['+rIdx+'][trigger_values][]'"
                                                                                           class="rounded border-border text-primary focus:ring-primary">
                                                                                    <span x-text="opt"></span>
                                                                                </label>
                                                                            </template>
                                                                            <template x-if="optionsForParent(rule.parent_item_number).length === 0">
                                                                                <span class="text-xs italic text-foreground/50">Define options or scale range on the parent question first.</span>
                                                                            </template>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </template>

                                                            <button type="button"
                                                                    @click="addConditionRule(group)"
                                                                    class="text-xs font-medium text-primary hover:underline">
                                                                + Add AND Condition
                                                            </button>
                                                        </div>
                                                    </div>
                                                </template>

                                                <button type="button"
                                                        @click="addConditionGroup(item)"
                                                        class="text-xs font-semibold text-primary hover:underline">
                                                    + Add OR Condition Group
                                                </button>
                                            </div>
                                        </div>

                                    </div>
                                </template>
                                
                                <div x-show="items.length === 0" class="text-center py-12 bg-muted/10 border border-dashed border-border rounded-3xl text-foreground/60">
                                    <svg class="mx-auto h-12 w-12 text-foreground/20 mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m-3-3v6m-9 1V7a2 2 0 012-2h6l2 2h6a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2z" /></svg>
                                    <p class="text-sm font-medium">No questions added yet. Click "Add Question" to start.</p>
                                </div>
                            </div>
                        </div>

                        <!-- Sub-Categories Tab -->
                        <div x-show="activeTab === 'subcats'" style="display: none;" class="pb-6">
                            <div class="flex justify-between items-center mb-4">
                                <h3 class="text-lg font-heading font-medium text-foreground">Sub-Categories</h3>
                                <button type="button" @click="addSubcategory()" class="btn-primary text-sm px-4 py-2">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4 inline-block mr-1"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                                    Add Sub-Category
                                </button>
                            </div>
                            <div class="mb-4 text-sm text-text-muted">
                                <p>Use sub-categories to group related questions together (e.g. "Depression", "Anxiety") and generate multiple scores within this category. If you don't define any sub-categories, all items contribute to a single total score.</p>
                            </div>

                            <template x-if="subcategories.length === 0">
                                <div class="p-8 text-center bg-muted/20 border border-dashed border-border rounded-xl mb-6">
                                    <p class="text-foreground/70 mb-2">This category has no sub-categories — all items contribute to a single total score.</p>
                                    <button type="button" @click="addSubcategory()" class="text-primary hover:text-primary-hover font-medium text-sm transition-colors">
                                        Add your first Sub-Category
                                    </button>
                                </div>
                            </template>
                            
                            <template x-if="subcategories.length > 0">
                                <div class="space-y-4 mb-6">
                                    <template x-for="(sub, index) in subcategories" :key="index">
                                        <div class="flex flex-col sm:flex-row sm:items-start gap-3 sm:gap-4 p-4 bg-background border border-border rounded-xl shadow-sm relative group">
                                            <input type="hidden" :name="'subcategories['+index+'][temp_id]'" :value="sub.temp_id">
                                            <div class="flex-grow">
                                                <label class="block text-sm font-medium text-foreground/80 mb-1 label-required">Name</label>
                                                <input type="text" x-model="sub.name" :name="'subcategories['+index+'][name]'" class="block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50" required>
                                            </div>
                                            <div class="w-full sm:w-24">
                                                <label class="block text-sm font-medium text-foreground/80 mb-1 label-required">Order</label>
                                                <input type="number" x-model="sub.display_order" :name="'subcategories['+index+'][display_order]'" class="block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50" required>
                                            </div>
                                            <div class="flex-shrink-0 flex flex-wrap items-center gap-2 sm:mt-7">
                                                <button type="button" @click="activeTab = 'items'; addItem(sub.id || sub.temp_id)" class="min-h-[44px] text-primary hover:text-primary-dark transition-colors px-3 py-2 flex items-center gap-1 text-sm font-medium bg-primary/5 rounded-lg border border-primary/20">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                                    Add Question
                                                </button>
                                                <button type="button" @click="removeSubcategory(index)" class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center text-red-500 hover:text-red-700 transition-colors p-2 bg-red-50 rounded-lg border border-red-100" title="Remove">
                                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>
                                                </button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>

                        <div class="flex items-center justify-end mt-8 sm:mt-12 pt-6 sm:pt-8 border-t border-border">
                            <button type="submit" class="btn-primary w-full sm:w-auto px-8">
                                {{ __('Create Category & Questions') }}
                            </button>
                        </div>
                    </form>
                </div>
                
                <!-- Bulk Add Modal -->
                <div x-show="showBulkAddModal" class="fixed inset-0 z-50 overflow-y-auto" x-cloak>
                    <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
                        <div x-show="showBulkAddModal" @click="showBulkAddModal = false" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="ease-in duration-200" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" class="fixed inset-0 transition-opacity bg-background/80" aria-hidden="true"></div>

                        <div x-show="showBulkAddModal" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" x-transition:leave="ease-in duration-200" x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100" x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" class="inline-block w-full max-w-2xl p-6 my-8 overflow-hidden text-left align-middle transition-all transform bg-card rounded-2xl shadow-xl border border-border">
                            <div class="flex justify-between items-center mb-5">
                                <h3 class="text-lg font-heading font-medium text-foreground">Bulk Add Questions</h3>
                                <button type="button" @click="showBulkAddModal = false" class="text-foreground/50 hover:text-foreground transition-colors p-1">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                </button>
                            </div>
                            
                            <div class="mt-2">
                                <p class="text-sm text-foreground/70 mb-4">Paste or type your questions below, <strong>one per line</strong>. Empty lines will be ignored.</p>
                                <textarea x-model="bulkAddText" rows="10" class="block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 text-sm" placeholder="1. I found it hard to wind down&#10;2. I was aware of dryness of my mouth&#10;3. I couldn't seem to experience any positive feeling at all"></textarea>
                            </div>

                            <div class="mt-6 flex justify-end gap-3">
                                <button type="button" @click="showBulkAddModal = false" class="btn-outline px-4 py-2 text-sm">Cancel</button>
                                <button type="button" @click="processBulkAdd()" class="btn-primary px-4 py-2 text-sm">Add Questions</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script nonce="{{ $cspNonce }}">
        function questionCategoryForm() {
            let oldItems = @json(old('items', []));
            if (typeof oldItems === 'object' && oldItems !== null && !Array.isArray(oldItems)) {
                oldItems = Object.values(oldItems);
            }
            oldItems = oldItems.map(item => {
                const rawGroups = Array.isArray(item.condition_groups) ? item.condition_groups : Object.values(item.condition_groups || {});
                const normalizedGroups = rawGroups.map(g => ({
                    rules: (Array.isArray(g?.rules) ? g.rules : Object.values(g?.rules || {})).map(r => ({
                        parent_item_number: r?.parent_item_number !== undefined && r?.parent_item_number !== null ? String(r.parent_item_number) : '',
                        trigger_values: Array.isArray(r?.trigger_values) ? r.trigger_values.map(String) : []
                    }))
                })).filter(g => g.rules.length > 0);
                const hasNonEmptyRule = normalizedGroups.some(g => g.rules.some(r => r.parent_item_number !== '' || r.trigger_values.length > 0));
                const isCond = (item.is_conditional !== undefined && item.is_conditional !== null)
                    ? (Number(item.is_conditional) === 1 || item.is_conditional === true)
                    : hasNonEmptyRule;

                return {
                    ...item,
                    uid: item.uid || 'existing_' + Date.now() + Math.random(),
                    response_type: item.response_type === 'text' ? 'text' : 'default',
                    useCustomOptions: (item.response_type !== 'text' && item.options && item.options.trim() !== '') ? true : false,
                    isConditional: isCond,
                    conditionGroups: (isCond && normalizedGroups.length > 0) ? normalizedGroups : [{ rules: [{ parent_item_number: '', trigger_values: [] }] }]
                };
            });

            if (oldItems.length === 0) {
                oldItems = [{
                    uid: 'existing_' + Date.now(),
                    item_number: 1,
                    prompt: '',
                    options: '',
                    response_type: 'default',
                    useCustomOptions: false,
                    isConditional: false,
                    conditionGroups: [{ rules: [{ parent_item_number: '', trigger_values: [] }] }],
                    question_subcategory_id: ''
                }];
            }

            let oldSubcategories = @json(old('subcategories', []));
            if (typeof oldSubcategories === 'object' && oldSubcategories !== null && !Array.isArray(oldSubcategories)) {
                oldSubcategories = Object.values(oldSubcategories);
            }
            oldSubcategories = oldSubcategories.map((sub, index) => ({
                ...sub,
                temp_id: sub.temp_id || 'temp_' + Date.now() + index
            }));

            return {
                activeTab: '{{ session('activeTab', 'items') }}',
                scaleType: '{{ old("scale_type", 'numeric_scale') }}',
                scaleMin: @json(old('scale_min', '')),
                scaleMax: @json(old('scale_max', '')),
                defaultOptionsText: @json(old('default_options', '')),
                scaleLabels: @json(old('scale_labels', (object)[])),
                items: oldItems,
                subcategories: oldSubcategories,
                showBulkAddModal: false,
                bulkAddText: '',
                bulkAddTargetSubId: '',
                bulkAddSuccessMessage: '',
                processBulkAdd() {
                    const lines = this.bulkAddText.split('\n').map(l => l.trim()).filter(l => l.length > 0);
                    if (lines.length === 0) {
                        this.showBulkAddModal = false;
                        return;
                    }
                    
                    let maxNum = 0;
                    if (this.items.length > 0) {
                        maxNum = Math.max(...this.items.map(i => parseInt(i.item_number) || 0));
                    }
                    
                    lines.forEach(line => {
                        maxNum++;
                        this.items.push({
                            uid: 'new_' + Date.now() + Math.random(),
                            item_number: maxNum,
                            prompt: line,
                            options: '',
                            response_type: 'default',
                            useCustomOptions: false,
                            isConditional: false,
                            conditionGroups: [{ rules: [{ parent_item_number: '', trigger_values: [] }] }],
                            question_subcategory_id: this.bulkAddTargetSubId || ''
                        });
                    });
                    
                    this.bulkAddText = '';
                    this.showBulkAddModal = false;
                    
                    this.bulkAddSuccessMessage = `${lines.length} questions added successfully.`;
                    setTimeout(() => {
                        this.bulkAddSuccessMessage = '';
                    }, 4000);
                },
                addItem(subId = '') {
                    const nextNum = this.items.length > 0 
                        ? Math.max(...this.items.map(i => parseInt(i.item_number) || 0)) + 1 
                        : 1;
                        
                    this.items.push({
                        uid: 'new_' + Date.now(),
                        item_number: nextNum,
                        prompt: '',
                        options: '',
                        response_type: 'default',
                        useCustomOptions: false,
                        isConditional: false,
                        conditionGroups: [{ rules: [{ parent_item_number: '', trigger_values: [] }] }],
                        question_subcategory_id: subId || ''
                    });
                },
                availableParentItems(item) {
                    const currentNum = parseInt(item.item_number) || 0;
                    return this.items
                        .filter(other => other.uid !== item.uid && other.response_type !== 'text' && (parseInt(other.item_number) || 0) < currentNum)
                        .sort((a, b) => (parseInt(a.item_number) || 0) - (parseInt(b.item_number) || 0));
                },
                optionsForParent(parentItemNumber) {
                    const parentNum = parseInt(parentItemNumber);
                    if (isNaN(parentNum)) return [];
                    if (this.scaleType === 'numeric_scale') {
                        const min = parseInt(this.scaleMin);
                        const max = parseInt(this.scaleMax);
                        if (isNaN(min) || isNaN(max) || max < min) return [];
                        const opts = [];
                        for (let n = min; n <= max; n++) opts.push(String(n));
                        return opts;
                    }
                    const parent = this.items.find(i => parseInt(i.item_number) === parentNum);
                    const customLines = (parent && parent.options) ? parent.options.split('\n').map(l => l.trim()).filter(Boolean) : [];
                    if (customLines.length > 0) return customLines;
                    return (this.defaultOptionsText || '').split('\n').map(l => l.trim()).filter(Boolean);
                },
                toggleConditional(item) {
                    if (item.isConditional && (!item.conditionGroups || item.conditionGroups.length === 0)) {
                        item.conditionGroups = [{ rules: [{ parent_item_number: '', trigger_values: [] }] }];
                    }
                },
                addConditionGroup(item) {
                    item.conditionGroups.push({ rules: [{ parent_item_number: '', trigger_values: [] }] });
                },
                removeConditionGroup(item, gIdx) {
                    if (item.conditionGroups.length > 1) {
                        item.conditionGroups.splice(gIdx, 1);
                    }
                },
                addConditionRule(group) {
                    group.rules.push({ parent_item_number: '', trigger_values: [] });
                },
                removeConditionRule(item, gIdx, rIdx) {
                    if (item.conditionGroups[gIdx].rules.length > 1) {
                        item.conditionGroups[gIdx].rules.splice(rIdx, 1);
                    }
                },
                removeItem(index) {
                    this.items.splice(index, 1);
                },
                addSubcategory() {
                    const nextOrder = this.subcategories.length > 0 
                        ? Math.max(...this.subcategories.map(s => parseInt(s.display_order) || 0)) + 1 
                        : 1;
                        
                    this.subcategories.push({
                        temp_id: 'temp_' + Date.now(),
                        name: '',
                        display_order: nextOrder
                    });
                },
                removeSubcategory(index) {
                    this.subcategories.splice(index, 1);
                }
            }
        }
    </script>
</x-staff-layout>

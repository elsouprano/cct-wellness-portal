@section('title')Edit Category: {{ \Illuminate\Support\Str::limit($category->label(), 30) }}@endsection
<x-staff-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 min-w-0">
            <div class="min-w-0">
                <h2 class="font-heading font-semibold text-xl text-foreground leading-tight break-words">
                    {{ __('Edit Question Category: ') }} {{ $category->label() }}
                </h2>
                <div class="text-xs text-foreground/50 font-mono mt-0.5">
                    Code: {{ $category->name }}
                </div>
            </div>
            <a href="{{ route('question-bank.index') }}" class="btn-secondary text-sm px-4 py-2 self-start sm:self-auto shrink-0">&larr; Back to Question Bank</a>
        </div>
    </x-slot>

    <div class="py-4 sm:py-8">
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="bg-white overflow-hidden shadow-sm rounded-2xl sm:rounded-3xl border border-border"
                 x-data="questionCategoryForm()">
                <div class="p-4 sm:p-8 bg-white">
                    <form method="POST" action="{{ route('question-bank.update', $category) }}" data-confirm="edit" data-confirm-title="Confirm Category Changes">
                        @csrf
                        @method('PUT')
                        
                        <p class="text-xs text-foreground/50 mb-4">
                            <span class="text-destructive font-bold" aria-hidden="true">*</span> Required field
                        </p>

                        <!-- Category Settings -->
                        <div class="mb-8 pb-8 border-b border-border">
                            <h3 class="text-lg font-heading font-medium text-foreground mb-4">Category Details</h3>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                                <div>
                                    <label for="name" class="block text-sm font-medium text-foreground/80 label-required">Category Code / Key</label>
                                    <input type="text" id="name" name="name" value="{{ old('name', $category->name) }}" placeholder="e.g. dass21, erq, cat..." class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors" required>
                                    <span class="text-xs text-foreground/50 mt-1 block">Identifier code used for scoring and correlation rules</span>
                                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                                </div>
                                
                                <div>
                                    <label for="display_name" class="block text-sm font-medium text-foreground/80">Official Full Name <span class="text-xs font-normal text-foreground/50">(Optional)</span></label>
                                    <input type="text" id="display_name" name="display_name" value="{{ old('display_name', $category->display_name) }}" placeholder="e.g. Depression Anxiety Stress Scales (DASS-21)" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors">
                                    <span class="text-xs text-foreground/50 mt-1 block">Shown to staff and students everywhere in place of the code</span>
                                    @if(strtolower($category->name) === 'rapid_headsss')
                                        <span class="text-xs text-foreground/60 mt-1 block italic">RAPID-HEADSSS domains: Home, Education/Employment, Activities, Drugs, Sexuality, Suicide/Depression, Safety.</span>
                                    @endif
                                    <x-input-error :messages="$errors->get('display_name')" class="mt-2" />
                                </div>
                            </div>

                            <div class="mb-6">
                                <label class="block text-sm font-medium text-foreground/80 mb-1">Assigned Year Levels</label>
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 mt-1">
                                    @foreach(['1st', '2nd', '3rd', '4th'] as $level)
                                        <label class="min-h-[44px] flex items-center gap-2 px-3 py-2 rounded-xl border border-border hover:bg-muted/30 cursor-pointer text-xs font-medium">
                                            <input type="checkbox" name="year_levels[]" value="{{ $level }}" {{ $category->isAssignedToYearLevel($level) ? 'checked' : '' }} class="rounded text-primary focus:ring-primary">
                                            <span>{{ $level }} Year</span>
                                        </label>
                                    @endforeach
                                </div>
                                <input type="hidden" name="year_level" value="{{ $category->year_level ?? '1st' }}">
                                <span class="text-xs text-foreground/50 mt-1 block">Check the year levels that will use this category in their assessments</span>
                                <x-input-error :messages="$errors->get('year_levels')" class="mt-2" />
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                                @php
                                    $currentScale = old('scale_type', $category->scale_type);
                                @endphp
                                <div>
                                    <label for="scale_type" class="block text-sm font-medium text-foreground/80 label-required">Scale Type</label>
                                    <select id="scale_type" name="scale_type" x-model="scaleType" :disabled="isLocked" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors disabled:bg-gray-100 disabled:cursor-not-allowed" required>
                                        <option value="numeric_scale" {{ $currentScale === 'numeric_scale' ? 'selected' : '' }}>Numeric Scale</option>
                                        <option value="multiple_choice_unscored" {{ $currentScale === 'multiple_choice_unscored' ? 'selected' : '' }}>Multiple Choice (Unscored)</option>
                                    </select>
                                    <span class="text-xs text-foreground/50 mt-1 block">Determines the options shown to students during the inventory</span>
                                    <x-input-error :messages="$errors->get('scale_type')" class="mt-2" />
                                </div>
                                
                                <template x-if="scaleType === 'numeric_scale'">
                                    <div class="col-span-1 md:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-4 sm:gap-6">
                                        <div>
                                            <label for="scale_min" class="block text-sm font-medium text-foreground/80 label-required">Scale Minimum</label>
                                            <input type="number" id="scale_min" name="scale_min" x-model.number="scaleMin" :disabled="isLocked" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors disabled:bg-gray-100 disabled:cursor-not-allowed" required>
                                            <x-input-error :messages="$errors->get('scale_min')" class="mt-2" />
                                        </div>
                                        <div>
                                            <label for="scale_max" class="block text-sm font-medium text-foreground/80 label-required">Scale Maximum</label>
                                            <input type="number" id="scale_max" name="scale_max" x-model.number="scaleMax" :disabled="isLocked" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors disabled:bg-gray-100 disabled:cursor-not-allowed" required>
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
                                                        <input type="text" :name="'scale_labels[' + (scaleMin + i - 1) + ']'" x-model="scaleLabels[scaleMin + i - 1]" :placeholder="'Label for ' + (scaleMin + i - 1) + '...'" :disabled="isLocked" class="block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors disabled:bg-gray-100 disabled:cursor-not-allowed">
                                                    </div>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                </template>

                                <template x-if="scaleType === 'multiple_choice_unscored'">
                                    <div>
                                        <label for="default_options" class="block text-sm font-medium text-foreground/80">Default Options <span class="text-xs font-normal text-foreground/50">(one per line, optional if every item has custom options)</span></label>
                                        <textarea id="default_options" name="default_options" x-model="defaultOptionsText" rows="3" placeholder="e.g.&#10;Never&#10;Sometimes&#10;Always" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors disabled:bg-gray-100 disabled:cursor-not-allowed" :disabled="isLocked">{{ old('default_options', is_array($category->default_options) ? implode("\n", $category->default_options) : '') }}</textarea>
                                        <x-input-error :messages="$errors->get('default_options')" class="mt-2" />
                                    </div>
                                </template>
                                
                                <div>
                                    <label for="display_order" class="block text-sm font-medium text-foreground/80 label-required">Display Order</label>
                                    <input type="number" id="display_order" name="display_order" value="{{ old('display_order', $category->display_order) }}" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors" required>
                                    <x-input-error :messages="$errors->get('display_order')" class="mt-2" />
                                </div>
                            </div>

                            <div>
                                <label for="instructions" class="block text-sm font-medium text-foreground/80">Instructions for Students</label>
                                <textarea id="instructions" name="instructions" rows="8" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 transition-colors text-base">{{ old('instructions', $category->instructions) }}</textarea>
                                <x-input-error :messages="$errors->get('instructions')" class="mt-2" />
                            </div>
                        </div>

                        <div class="flex space-x-3 sm:space-x-4 mb-6 border-b border-border overflow-x-auto overflow-y-hidden">
                            <button type="button" @click="activeTab = 'items'" :class="activeTab === 'items' ? 'border-primary text-primary' : 'border-transparent text-foreground/60 hover:text-foreground hover:border-border'" class="min-h-[44px] py-2.5 px-3 sm:px-4 border-b-2 font-medium text-sm transition-colors whitespace-nowrap">
                                Questions (<span x-text="items.length"></span>)
                            </button>
                            <button type="button" @click="activeTab = 'parts'" :class="activeTab === 'parts' ? 'border-primary text-primary' : 'border-transparent text-foreground/60 hover:text-foreground hover:border-border'" class="min-h-[44px] py-2.5 px-3 sm:px-4 border-b-2 font-medium text-sm transition-colors whitespace-nowrap">
                                Parts / Sections (<span x-text="parts.length"></span>)
                            </button>
                            <button type="button" @click="activeTab = 'subcats'" :class="activeTab === 'subcats' ? 'border-primary text-primary' : 'border-transparent text-foreground/60 hover:text-foreground hover:border-border'" class="min-h-[44px] py-2.5 px-3 sm:px-4 border-b-2 font-medium text-sm transition-colors whitespace-nowrap">
                                Sub-Categories
                            </button>
                            <button type="button" @click="activeTab = 'pairs'" :class="activeTab === 'pairs' ? 'border-primary text-primary' : 'border-transparent text-foreground/60 hover:text-foreground hover:border-border'" class="min-h-[44px] py-2.5 px-3 sm:px-4 border-b-2 font-medium text-sm transition-colors whitespace-nowrap">
                                Correlated Pairs
                            </button>
                            <button type="button" @click="activeTab = 'ranges'" :class="activeTab === 'ranges' ? 'border-primary text-primary' : 'border-transparent text-foreground/60 hover:text-foreground hover:border-border'" class="min-h-[44px] py-2.5 px-3 sm:px-4 border-b-2 font-medium text-sm transition-colors whitespace-nowrap">
                                Interpretation Ranges
                            </button>
                            <button type="button" @click="activeTab = 'preview'" :class="activeTab === 'preview' ? 'border-primary text-primary' : 'border-transparent text-foreground/60 hover:text-foreground hover:border-border'" class="min-h-[44px] py-2.5 px-3 sm:px-4 border-b-2 font-medium text-sm transition-colors whitespace-nowrap">
                                Student Preview
                            </button>
                        </div>

                        <!-- Questions / Items Tab -->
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
                                <div class="flex items-center gap-2" x-show="!isLocked">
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
                                        
                                        <!-- Hidden field for actual database ID -->
                                        <input type="hidden" x-model="item.id" :name="'items['+index+'][id]'">

                                        <!-- Single Row Grid for Item, Question, and Sub-Category -->
                                        <div class="grid grid-cols-1 md:grid-cols-12 gap-4 md:gap-6 items-start">
                                            
                                            <!-- ITEM # (2 columns) -->
                                            <div class="md:col-span-2">
                                                <div class="flex items-center gap-2 mb-1.5">
                                                    <button type="button" @click="removeItem(index)" class="text-foreground/50 hover:text-error transition-colors cursor-pointer" title="Remove question" x-show="!isLocked">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                                    </button>
                                                    <label :for="'items['+index+'][item_number]'" class="block text-xs font-semibold text-foreground/50 tracking-wider uppercase label-required">Item #</label>
                                                </div>
                                                <input type="number" x-model="item.item_number" :name="'items['+index+'][item_number]'" class="block w-full rounded-xl border-primary/20 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-20 transition-all text-sm py-2.5 px-3" :readonly="isLocked" required>
                                            </div>
                                            
                                            <!-- QUESTION / PROMPT (7 columns) -->
                                            <div class="md:col-span-7">
                                                <label :for="'items['+index+'][prompt]'" class="block text-xs font-semibold text-foreground/50 tracking-wider uppercase mb-1.5 label-required">Question / Prompt</label>
                                                <input type="text" x-model="item.prompt" :name="'items['+index+'][prompt]'" class="block w-full rounded-xl border-primary/20 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-20 transition-all text-sm py-2.5 px-3" :readonly="isLocked" required>
                                            </div>

                                            <!-- SUB-CATEGORY (3 columns) -->
                                            <div class="md:col-span-3">
                                                <label :for="'items['+index+'][question_subcategory_id]'" class="block text-xs font-semibold text-foreground/50 tracking-wider uppercase mb-1.5">Sub-Category</label>
                                                <select x-model="item.question_subcategory_id" :name="'items['+index+'][question_subcategory_id]'" class="block w-full rounded-xl border-primary/20 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-20 transition-all text-sm py-2.5 px-3 bg-white" :disabled="isLocked">
                                                    <option value="">None (Total Score)</option>
                                                    <template x-for="sub in subcategories" :key="sub.id || sub.temp_id">
                                                        <option :value="sub.id || sub.temp_id" x-text="sub.name"></option>
                                                    </template>
                                                </select>
                                                <template x-if="isLocked">
                                                    <input type="hidden" :name="'items['+index+'][question_subcategory_id]'" :value="item.question_subcategory_id">
                                                </template>
                                            </div>

                                        </div>

                                        <!-- Answer Format & Part Selector -->
                                        <div class="mt-4 pt-3 border-t border-border/60 grid grid-cols-1 sm:grid-cols-2 gap-3 items-center">
                                            <div class="flex flex-wrap items-center gap-2.5">
                                                <label :for="'items_' + index + '_response_type'" class="text-xs font-semibold text-foreground/60 uppercase tracking-wider">Answer Type</label>
                                                <select :id="'items_' + index + '_response_type'"
                                                        x-model="item.response_type"
                                                        :disabled="isLocked"
                                                        @change="onResponseTypeChange(item)"
                                                        :name="'items['+index+'][response_type]'"
                                                        class="rounded-lg border-border text-xs py-1.5 px-2.5 bg-white disabled:bg-gray-100 disabled:cursor-not-allowed">
                                                    <option value="default">Category Default (Options / Scale)</option>
                                                    <option value="multiple_choice">Multiple Choice (Single Answer)</option>
                                                    <option value="multiple_select">Multiple Select (Checkboxes)</option>
                                                    <option value="likert_scale">Likert Scale (Single Statement)</option>
                                                    <option value="likert_matrix">Likert Matrix (Multiple Statements)</option>
                                                    <option value="text">Textbox / Short Answer</option>
                                                </select>
                                                <template x-if="isLocked">
                                                    <input type="hidden" :name="'items['+index+'][response_type]'" :value="item.response_type">
                                                </template>
                                            </div>

                                            <div class="flex flex-wrap items-center gap-2.5">
                                                <label :for="'items_' + index + '_part'" class="text-xs font-semibold text-foreground/60 uppercase tracking-wider">Part / Section</label>
                                                <select :id="'items_' + index + '_part'"
                                                        x-model="item.question_part_id"
                                                        x-effect="$nextTick(() => { $el.value = String(item.question_part_id ?? ''); })"
                                                        :disabled="isLocked"
                                                        :name="'items['+index+'][question_part_id]'"
                                                        class="rounded-lg border-border text-xs py-1.5 px-2.5 bg-white flex-1 min-w-[160px] disabled:bg-gray-100 disabled:cursor-not-allowed">
                                                    <option value="">None (No Part Header)</option>
                                                    <template x-for="part in parts" :key="part.id || part.temp_id">
                                                        <option :value="String(part.id || part.temp_id)" :selected="String(part.id || part.temp_id) === String(item.question_part_id)" x-text="part.title || '(Untitled Part)'"></option>
                                                    </template>
                                                </select>
                                                <template x-if="isLocked">
                                                    <input type="hidden" :name="'items['+index+'][question_part_id]'" :value="item.question_part_id">
                                                </template>
                                            </div>
                                        </div>
                                        <p x-show="item.response_type === 'text'" x-cloak class="mt-2 text-xs text-foreground/50">
                                            Students will see a free-text input box for this question. Excluded from numeric scoring.
                                        </p>

                                        <!-- Likert Scale / Matrix Configuration -->
                                        <div x-show="item.response_type === 'likert_scale' || item.response_type === 'likert_matrix'" x-cloak class="mt-4 pt-3 border-t border-border/60 space-y-3 bg-muted/15 p-3.5 rounded-xl border border-border/70">
                                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                                <div>
                                                    <label class="block text-[11px] font-semibold uppercase text-foreground/60 mb-1">Scale Min</label>
                                                    <input type="number"
                                                           x-model.number="item.response_config.scale_min"
                                                           :readonly="isLocked"
                                                           :disabled="item.response_type !== 'likert_scale' && item.response_type !== 'likert_matrix'"
                                                           :name="'items['+index+'][response_config][scale_min]'"
                                                           class="block w-full rounded-lg border-border text-xs py-1.5 px-2.5 bg-white">
                                                </div>
                                                <div>
                                                    <label class="block text-[11px] font-semibold uppercase text-foreground/60 mb-1">Scale Max</label>
                                                    <input type="number"
                                                           x-model.number="item.response_config.scale_max"
                                                           :readonly="isLocked"
                                                           :disabled="item.response_type !== 'likert_scale' && item.response_type !== 'likert_matrix'"
                                                           :name="'items['+index+'][response_config][scale_max]'"
                                                           class="block w-full rounded-lg border-border text-xs py-1.5 px-2.5 bg-white">
                                                </div>
                                            </div>

                                            <div x-show="likertScalePoints(item.response_config).length > 0">
                                                <span class="block text-[11px] font-semibold uppercase text-foreground/60 mb-1.5">Scale Labels (Optional)</span>
                                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                    <template x-for="pt in likertScalePoints(item.response_config)" :key="pt">
                                                        <div class="flex items-center gap-2">
                                                            <span class="w-7 h-7 rounded-md bg-primary/10 text-primary font-bold text-xs inline-flex items-center justify-center shrink-0" x-text="pt"></span>
                                                            <input type="text"
                                                                   x-model="item.response_config.scale_labels[String(pt)]"
                                                                   :readonly="isLocked"
                                                                   :disabled="item.response_type !== 'likert_scale' && item.response_type !== 'likert_matrix'"
                                                                   :name="'items['+index+'][response_config][scale_labels]['+pt+']'"
                                                                   :placeholder="'Label for ' + pt"
                                                                   class="block w-full rounded-lg border-border text-xs py-1.5 px-2.5 bg-white">
                                                        </div>
                                                    </template>
                                                </div>
                                            </div>

                                            <div x-show="item.response_type === 'likert_matrix'" class="pt-2 border-t border-border/60 space-y-2">
                                                <div class="flex items-center justify-between gap-2">
                                                    <span class="text-[11px] font-semibold uppercase text-foreground/60">Matrix Statements / Rows</span>
                                                    <button type="button" x-show="!isLocked" @click="addMatrixRow(item)" class="text-xs font-semibold text-primary hover:underline">+ Add Statement</button>
                                                </div>
                                                <template x-for="(row, rIdx) in item.response_config.rows" :key="rIdx">
                                                    <div class="flex items-center gap-2">
                                                        <input type="hidden"
                                                               :disabled="item.response_type !== 'likert_matrix'"
                                                               :name="'items['+index+'][response_config][rows]['+rIdx+'][key]'"
                                                               :value="row.key || ('r' + (rIdx + 1))">
                                                        <span class="text-xs font-mono text-foreground/50 w-7 text-center" x-text="(rIdx + 1) + '.'"></span>
                                                        <input type="text"
                                                               x-model="row.label"
                                                               :readonly="isLocked"
                                                               :disabled="item.response_type !== 'likert_matrix'"
                                                               :name="'items['+index+'][response_config][rows]['+rIdx+'][label]'"
                                                               placeholder="Enter statement text..."
                                                               class="block w-full rounded-lg border-border text-xs py-1.5 px-2.5 bg-white">
                                                        <button type="button" x-show="!isLocked && item.response_config.rows.length > 1" @click="removeMatrixRow(item, rIdx)" class="text-xs text-destructive hover:underline px-1.5">Remove</button>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>

                                        <!-- Per-Question Custom Options (Multiple Choice / Multiple Select) -->
                                        <div x-show="item.response_type === 'multiple_choice' || item.response_type === 'multiple_select' || (scaleType === 'multiple_choice_unscored' && item.response_type === 'default')" x-cloak class="mt-4 pt-3 border-t border-border/60">
                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                <label class="inline-flex items-center gap-2 text-xs font-medium text-foreground/80 select-none"
                                                       :class="isLocked ? 'cursor-not-allowed opacity-70' : 'cursor-pointer'">
                                                    <input type="checkbox"
                                                           x-model="item.useCustomOptions"
                                                           :disabled="isLocked"
                                                           @change="if (!item.useCustomOptions && !isLocked) { item.options = ''; }"
                                                           class="rounded border-border text-primary focus:ring-primary disabled:cursor-not-allowed">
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
                                                          :readonly="isLocked"
                                                          :class="isLocked ? 'bg-gray-100 cursor-not-allowed' : ''"
                                                          class="block w-full rounded-xl border-primary/20 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-20 transition-all text-sm py-2 px-3"></textarea>
                                            </div>
                                        </div>

                                        <!-- Conditional / Branching Logic -->
                                        <div class="mt-4 pt-3 border-t border-border/60">
                                            <input type="hidden" :name="'items['+index+'][is_conditional]'" :value="item.isConditional ? '1' : '0'">
                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                <label class="inline-flex items-center gap-2 text-xs font-medium text-foreground/80 select-none"
                                                       :class="isLocked ? 'cursor-not-allowed opacity-70' : 'cursor-pointer'">
                                                    <input type="checkbox"
                                                           x-model="item.isConditional"
                                                           :disabled="isLocked"
                                                           @change="toggleConditional(item)"
                                                           class="rounded border-border text-primary focus:ring-primary disabled:cursor-not-allowed">
                                                    <span>Conditional question (only show based on earlier answer)</span>
                                                </label>
                                                <span x-show="!item.isConditional" class="text-xs text-foreground/50">
                                                    Always shown to students
                                                </span>
                                            </div>

                                            <div x-show="!item.isConditional && item.hadSavedConditions" x-cloak class="mt-2 text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                                                Warning: Unchecking this will remove existing conditions and make this question always visible to students.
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
                                                                        x-show="!isLocked && item.conditionGroups.length > 1"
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
                                                                                    :disabled="!item.isConditional || isLocked"
                                                                                    @change="rule.trigger_values = []"
                                                                                    :name="'items['+index+'][condition_groups]['+gIdx+'][rules]['+rIdx+'][parent_item_number]'"
                                                                                    class="block w-full rounded-lg border-border text-xs py-2 px-2.5 bg-white disabled:bg-gray-100 disabled:cursor-not-allowed">
                                                                                <option value="">Select earlier question...</option>
                                                                                <template x-for="parent in availableParentItems(item)" :key="parent.uid">
                                                                                    <option :value="String(parent.item_number)" :selected="String(parent.item_number) === String(rule.parent_item_number)" x-text="'Q' + parent.item_number + ': ' + (parent.prompt ? parent.prompt.slice(0, 60) : '(Untitled)')"></option>
                                                                                </template>
                                                                            </select>
                                                                        </div>
                                                                        <button type="button"
                                                                                x-show="!isLocked && group.rules.length > 1"
                                                                                @click="removeConditionRule(item, gIdx, rIdx)"
                                                                                class="self-end text-xs text-destructive hover:underline px-2 py-2">
                                                                            Remove
                                                                        </button>
                                                                    </div>

                                                                    <div x-show="rule.parent_item_number !== ''">
                                                                        <span class="block text-[11px] font-semibold text-foreground/60 uppercase mb-1">Matches any of these answers:</span>
                                                                        <div class="flex flex-wrap gap-2">
                                                                            <template x-for="opt in optionsForParent(rule.parent_item_number)" :key="opt">
                                                                                <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-border bg-muted/15 text-xs"
                                                                                       :class="isLocked ? 'cursor-not-allowed opacity-70' : 'cursor-pointer hover:bg-muted/30'">
                                                                                    <input type="checkbox"
                                                                                           :value="opt"
                                                                                           :disabled="!item.isConditional || isLocked"
                                                                                           x-model="rule.trigger_values"
                                                                                           :name="'items['+index+'][condition_groups]['+gIdx+'][rules]['+rIdx+'][trigger_values][]'"
                                                                                           class="rounded border-border text-primary focus:ring-primary disabled:cursor-not-allowed">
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
                                                                    x-show="!isLocked"
                                                                    @click="addConditionRule(group)"
                                                                    class="text-xs font-medium text-primary hover:underline">
                                                                + Add AND Condition
                                                            </button>
                                                        </div>
                                                    </div>
                                                </template>

                                                <button type="button"
                                                        x-show="!isLocked"
                                                        @click="addConditionGroup(item)"
                                                        class="text-xs font-semibold text-primary hover:underline">
                                                    + Add OR Condition Group
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                                
                                <div x-show="items.length === 0 && subcategories.length === 0" class="text-center py-12 bg-muted/10 border border-dashed border-border rounded-3xl text-foreground/60">
                                    <svg class="mx-auto h-12 w-12 text-foreground/20 mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m-3-3v6m-9 1V7a2 2 0 012-2h6l2 2h6a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2z" /></svg>
                                    <p class="text-sm font-medium">No questions in this category. Click "Add Question" to start.</p>
                                </div>
                            </div>
                        </div>

                        <!-- Parts / Sections Tab -->
                        <div x-show="activeTab === 'parts'" style="display: none;" class="pb-6">
                            <div class="flex justify-between items-center mb-4">
                                <h3 class="text-lg font-heading font-medium text-foreground">Questionnaire Parts / Sections</h3>
                                <button type="button" @click="addPart()" class="btn-primary text-sm px-4 py-2" x-show="!isLocked">
                                    + Add Part
                                </button>
                            </div>
                            <p class="mb-4 text-sm text-foreground/60">
                                Optional visual sections (e.g. "Part I: Personal Information", "Part II: Study Habits") shown with headers and instructions on the student form.
                            </p>

                            <template x-if="parts.length === 0">
                                <div class="p-8 text-center bg-muted/20 border border-dashed border-border rounded-xl mb-6">
                                    <p class="text-foreground/70 mb-2">No parts defined — questions will appear in a single continuous list.</p>
                                    <button type="button" @click="addPart()" class="text-primary hover:text-primary-hover font-medium text-sm" x-show="!isLocked">Add your first Part</button>
                                </div>
                            </template>

                            <div x-show="parts.length > 0" class="space-y-4 mb-6">
                                <template x-for="(part, pIdx) in parts" :key="part.id || part.temp_id || pIdx">
                                    <div class="p-4 bg-background border border-border rounded-xl shadow-sm space-y-3">
                                        <input type="hidden" :name="'parts['+pIdx+'][id]'" :value="part.id || ''">
                                        <input type="hidden" :name="'parts['+pIdx+'][temp_id]'" :value="part.temp_id || ''">
                                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-start">
                                            <div class="sm:col-span-8">
                                                <label class="block text-xs font-semibold uppercase text-foreground/60 mb-1 label-required">Part Title</label>
                                                <input type="text" x-model="part.title" :name="'parts['+pIdx+'][title]'" :readonly="isLocked" placeholder="e.g. Part I: Social Engagement" class="block w-full rounded-xl border-border text-sm" required>
                                            </div>
                                            <div class="sm:col-span-2">
                                                <label class="block text-xs font-semibold uppercase text-foreground/60 mb-1 label-required">Order</label>
                                                <input type="number" x-model.number="part.display_order" :name="'parts['+pIdx+'][display_order]'" :readonly="isLocked" class="block w-full rounded-xl border-border text-sm" required>
                                            </div>
                                            <div class="sm:col-span-2 flex items-center gap-1.5 sm:mt-6" x-show="!isLocked">
                                                <button type="button" @click="movePart(pIdx, -1)" :disabled="pIdx === 0" class="btn-secondary px-2 py-1.5 text-xs disabled:opacity-40" title="Move Up">&uarr;</button>
                                                <button type="button" @click="movePart(pIdx, 1)" :disabled="pIdx === parts.length - 1" class="btn-secondary px-2 py-1.5 text-xs disabled:opacity-40" title="Move Down">&darr;</button>
                                                <button type="button" @click="removePart(pIdx)" class="text-xs text-destructive hover:underline px-2 py-1.5">Remove</button>
                                            </div>
                                        </div>
                                        <div>
                                            <label class="block text-xs font-semibold uppercase text-foreground/60 mb-1">Instructions / Description (Optional)</label>
                                            <textarea x-model="part.description" :name="'parts['+pIdx+'][description]'" :readonly="isLocked" rows="2" placeholder="Optional instructions displayed under this part header..." class="block w-full rounded-xl border-border text-sm"></textarea>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- Student Preview Tab -->
                        <div x-show="activeTab === 'preview'" style="display: none;" class="pb-6 space-y-4">
                            <div class="p-4 rounded-xl bg-primary/5 border border-primary/20">
                                <h3 class="text-base font-heading font-semibold text-foreground">Live Student Form Preview</h3>
                                <p class="text-xs text-foreground/60 mt-0.5">Read-only preview of how parts, question formats, scales, and matrices will appear to students.</p>
                            </div>
                            <template x-for="(item, pIndex) in items" :key="'prev_' + item.uid">
                                <div class="space-y-3">
                                    <template x-if="partHeaderForPreview(pIndex)">
                                        <div class="p-3.5 rounded-xl bg-muted/40 border-l-4 border-primary">
                                            <h4 class="text-sm font-bold text-foreground" x-text="partHeaderForPreview(pIndex).title"></h4>
                                            <p x-show="partHeaderForPreview(pIndex).description" class="text-xs text-foreground/70 mt-0.5" x-text="partHeaderForPreview(pIndex).description"></p>
                                        </div>
                                    </template>
                                    <div class="p-4 rounded-xl border border-border bg-white space-y-2.5">
                                        <div class="flex items-start justify-between gap-2">
                                            <p class="text-sm font-medium text-foreground">
                                                <span class="font-bold text-primary mr-1" x-text="'Q' + item.item_number + '.'"></span>
                                                <span x-text="item.prompt || '(Untitled question)'"></span>
                                            </p>
                                            <span x-show="item.isConditional" class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold uppercase shrink-0">Conditional</span>
                                        </div>
                                        <template x-if="item.response_type === 'text'">
                                            <input type="text" disabled placeholder="Student types short answer here..." class="block w-full rounded-lg border-border bg-muted/20 text-xs">
                                        </template>
                                        <template x-if="item.response_type === 'likert_scale'">
                                            <div class="flex flex-wrap gap-2">
                                                <template x-for="pt in likertScalePoints(item.response_config)" :key="pt">
                                                    <div class="px-3 py-1.5 rounded-lg border border-border bg-muted/15 text-xs text-center">
                                                        <div class="font-bold text-primary" x-text="pt"></div>
                                                        <div class="text-[10px] text-foreground/60" x-text="(item.response_config.scale_labels && item.response_config.scale_labels[String(pt)]) || ''"></div>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>
                                        <template x-if="item.response_type === 'likert_matrix'">
                                            <div class="overflow-x-auto border border-border rounded-lg">
                                                <table class="min-w-full text-xs">
                                                    <thead class="bg-muted/30">
                                                        <tr>
                                                            <th class="text-left px-3 py-2 font-semibold">Statement</th>
                                                            <template x-for="pt in likertScalePoints(item.response_config)" :key="pt">
                                                                <th class="px-2 py-2 text-center font-semibold">
                                                                    <div x-text="pt"></div>
                                                                    <div class="text-[10px] font-normal text-foreground/60" x-text="(item.response_config.scale_labels && item.response_config.scale_labels[String(pt)]) || ''"></div>
                                                                </th>
                                                            </template>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-border/60">
                                                        <template x-for="(row, rIdx) in (item.response_config.rows || [])" :key="rIdx">
                                                            <tr>
                                                                <td class="px-3 py-2" x-text="row.label || '(Empty statement)'"></td>
                                                                <template x-for="pt in likertScalePoints(item.response_config)" :key="pt">
                                                                    <td class="px-2 py-2 text-center"><input type="radio" disabled></td>
                                                                </template>
                                                            </tr>
                                                        </template>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <!-- Sub-Categories Tab -->
                        <div x-show="activeTab === 'subcats'" style="display: none;" class="pb-6">
                            <div class="flex justify-between items-center mb-4">
                                <h3 class="text-lg font-heading font-medium text-foreground">Sub-Categories</h3>
                                <button type="button" @click="addSubcategory()" class="btn-primary text-sm px-4 py-2" x-show="!isLocked">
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
                                    <button type="button" @click="addSubcategory()" class="text-primary hover:text-primary-hover font-medium text-sm transition-colors" x-show="!isLocked">
                                        Add your first Sub-Category
                                    </button>
                                </div>
                            </template>
                            
                            <template x-if="subcategories.length > 0">
                                <div class="space-y-4 mb-6">
                                    <template x-for="(sub, index) in subcategories" :key="index">
                                        <div class="flex flex-col sm:flex-row sm:items-start gap-3 sm:gap-4 p-4 bg-background border border-border rounded-xl shadow-sm relative group">
                                            <input type="hidden" :name="'subcategories['+index+'][id]'" :value="sub.id">
                                            <input type="hidden" :name="'subcategories['+index+'][temp_id]'" :value="sub.temp_id">
                                            <div class="flex-grow">
                                                <label class="block text-sm font-medium text-foreground/80 mb-1 label-required">Name</label>
                                                <input type="text" x-model="sub.name" :name="'subcategories['+index+'][name]'" class="block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50" :readonly="isLocked" required>
                                            </div>
                                            <div class="w-full sm:w-24">
                                                <label class="block text-sm font-medium text-foreground/80 mb-1 label-required">Order</label>
                                                <input type="number" x-model="sub.display_order" :name="'subcategories['+index+'][display_order]'" class="block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50" :readonly="isLocked" required>
                                            </div>
                                            <div class="flex-shrink-0 flex flex-wrap items-center gap-2 sm:mt-7">
                                                <button type="button" @click="activeTab = 'items'; addItem(sub.id || sub.temp_id)" class="min-h-[44px] text-primary hover:text-primary-dark transition-colors px-3 py-2 flex items-center gap-1 text-sm font-medium bg-primary/5 rounded-lg border border-primary/20" x-show="!isLocked">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                                    Add Question
                                                </button>
                                                <button type="button" @click="removeSubcategory(index)" class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center text-red-500 hover:text-red-700 transition-colors p-2 bg-red-50 rounded-lg border border-red-100" x-show="!isLocked" title="Remove">
                                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>
                                                </button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>

                        <!-- Correlated Pairs Tab -->
                        <div x-show="activeTab === 'pairs'" style="display: none;">
                            <div class="flex justify-between items-center mb-4">
                                <div>
                                    <h3 class="text-lg font-heading font-medium text-foreground">Correlated Question Pairs</h3>
                                    <p class="text-sm text-foreground/70">Define logical relationships between questions to detect contradictions.</p>
                                </div>
                                <button type="button" @click="addPair()" class="btn-secondary text-sm px-3 py-1.5 flex items-center gap-1" x-show="!isLocked && availableItems.length >= 2">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                    Add Pair
                                </button>
                            </div>
                            
                            <x-input-error :messages="$errors->get('pairs')" class="mb-4" />

                            <div x-show="availableItems.length < 2" class="mb-4 p-4 bg-warning/10 border-l-4 border-warning text-warning-dark text-sm rounded-r-lg">
                                You must save at least two questions before you can define pairs.
                            </div>

                            <div class="space-y-4">
                                <template x-for="(pair, index) in pairs" :key="pair.uid">
                                    <div class="bg-muted/20 p-5 rounded-2xl border border-border">
                                        
                                        <!-- Hidden field for actual database ID -->
                                        <input type="hidden" x-model="pair.id" :name="'pairs['+index+'][id]'">

                                        <div class="flex justify-end mb-2" x-show="!isLocked">
                                            <button type="button" @click="removePair(index)" class="text-error/70 hover:text-error hover:bg-error/10 p-1.5 rounded-lg transition-colors flex items-center gap-1 text-sm" title="Remove pair">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                                Remove Pair
                                            </button>
                                        </div>

                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                            <div>
                                                <label class="block text-sm font-medium text-foreground/80">Question A</label>
                                                <select x-model="pair.question_item_id_a" :name="'pairs['+index+'][question_item_id_a]'" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50" :disabled="isLocked" required>
                                                    <option value="" disabled>Select Question A</option>
                                                    <template x-for="avail in availableItems" :key="avail.id">
                                                        <option :value="avail.actualId" x-text="avail.label" :disabled="pair.question_item_id_b == avail.actualId"></option>
                                                    </template>
                                                </select>
                                                <template x-if="isLocked">
                                                    <input type="hidden" :name="'pairs['+index+'][question_item_id_a]'" :value="pair.question_item_id_a">
                                                </template>
                                            </div>
                                            <div>
                                                <label class="block text-sm font-medium text-foreground/80">Question B</label>
                                                <select x-model="pair.question_item_id_b" :name="'pairs['+index+'][question_item_id_b]'" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50" :disabled="isLocked" required>
                                                    <option value="" disabled>Select Question B</option>
                                                    <template x-for="avail in availableItems" :key="avail.id">
                                                        <option :value="avail.actualId" x-text="avail.label" :disabled="pair.question_item_id_a == avail.actualId"></option>
                                                    </template>
                                                </select>
                                                <template x-if="isLocked">
                                                    <input type="hidden" :name="'pairs['+index+'][question_item_id_b]'" :value="pair.question_item_id_b">
                                                </template>
                                            </div>
                                        </div>

                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                            <div>
                                                <label class="block text-sm font-medium text-foreground/80">Relationship Type</label>
                                                <select x-model="pair.relationship_type" :name="'pairs['+index+'][relationship_type]'" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50" :disabled="isLocked" required>
                                                    <option value="similar">Similar (Answers should be close)</option>
                                                    <option value="inverse">Inverse (Answers should be opposite)</option>
                                                </select>
                                                <template x-if="isLocked">
                                                    <input type="hidden" :name="'pairs['+index+'][relationship_type]'" :value="pair.relationship_type">
                                                </template>
                                            </div>
                                            <div>
                                                <label class="block text-sm font-medium text-foreground/80">Contradiction Threshold (%)</label>
                                                <div class="flex items-center mt-1">
                                                    <input type="number" step="0.01" min="0" max="100" x-model="pair.contradiction_threshold" :name="'pairs['+index+'][contradiction_threshold]'" class="block w-full rounded-l-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50" :readonly="isLocked" required>
                                                    <span class="inline-flex items-center px-3 rounded-r-xl border border-l-0 border-border bg-muted text-foreground/60 text-sm">%</span>
                                                </div>
                                            </div>
                                        </div>

                                        <div>
                                            <label class="block text-sm font-medium text-foreground/80">Notes / Reason for Pairing</label>
                                            <textarea x-model="pair.notes" :name="'pairs['+index+'][notes]'" rows="2" class="mt-1 block w-full rounded-xl border-border shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50" placeholder="e.g. These two questions measure identical sentiments." :readonly="isLocked"></textarea>
                                        </div>
                                    </div>
                                </template>
                                
                                <div x-show="pairs.length === 0" class="text-center py-8 bg-muted/20 border border-dashed border-border rounded-2xl text-foreground/60">
                                    No pairs defined yet. Click "Add Pair" to start.
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center justify-end mt-8 sm:mt-12 pt-6 sm:pt-8 border-t border-border" x-show="activeTab !== 'ranges'">
                            <button type="submit" class="btn-primary w-full sm:w-auto px-8">
                                {{ __('Update Category & Questions') }}
                            </button>
                        </div>
                    </form>

                        <!-- Interpretation Ranges Tab -->
                        <div x-show="activeTab === 'ranges'" class="mt-6">
                            <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-2 mb-4">
                                <h3 class="text-lg font-heading font-medium text-foreground">Interpretation Ranges</h3>
                                <p class="text-sm text-foreground/70">Define custom score bands and labels. These will replace the raw scores in views.</p>
                            </div>

                            @if(session('success'))
                                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative mb-4" role="alert">
                                    <span class="block sm:inline">{{ session('success') }}</span>
                                </div>
                            @endif
                            
                            @if($errors->any())
                                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert">
                                    <ul class="list-disc pl-5">
                                        @foreach($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <div class="space-y-6">
                                @foreach($category->interpretationRanges as $range)
                                    @php $isThisRangeOld = (string) old('_range_id') === (string) $range->id; @endphp
                                    <div x-data="{ isEditing: false, showWarning: false }">
                                    <form method="POST" action="{{ route('interpretation-ranges.update', ['question_category' => $category, 'range' => $range]) }}" data-confirm="edit" data-confirm-title="Confirm Range Changes" class="bg-muted p-4 rounded-xl border border-border">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="_range_id" value="{{ $range->id }}">
                                        <div class="flex flex-wrap md:flex-nowrap gap-4 items-end">
                                            <div class="w-full md:w-32">
                                                <label class="block text-xs font-medium text-foreground/80">Subscale</label>
                                                <input type="text" name="subscale_tag" value="{{ $isThisRangeOld ? old('subscale_tag', $range->subscale_tag) : $range->subscale_tag }}" :disabled="!isEditing" class="mt-1 block w-full text-sm rounded-lg border-border disabled:opacity-50">
                                            </div>
                                            <div class="w-full md:w-20">
                                                <label class="block text-xs font-medium text-foreground/80 label-required">Min</label>
                                                <input type="number" name="min_score" value="{{ $isThisRangeOld ? old('min_score', $range->min_score) : $range->min_score }}" :disabled="!isEditing" class="mt-1 block w-full text-sm rounded-lg border-border disabled:opacity-50">
                                            </div>
                                            <div class="w-full md:w-20">
                                                <label class="block text-xs font-medium text-foreground/80 label-required">Max</label>
                                                <input type="number" name="max_score" value="{{ $isThisRangeOld ? old('max_score', $range->max_score) : $range->max_score }}" :disabled="!isEditing" class="mt-1 block w-full text-sm rounded-lg border-border disabled:opacity-50">
                                            </div>
                                            <div class="w-full md:w-40">
                                                <label class="block text-xs font-medium text-foreground/80 label-required">Label</label>
                                                <input type="text" name="label" value="{{ $isThisRangeOld ? old('label', $range->label) : $range->label }}" :disabled="!isEditing" class="mt-1 block w-full text-sm rounded-lg border-border disabled:opacity-50">
                                            </div>
                                            <div class="w-full md:w-32">
                                                <label class="block text-xs font-medium text-foreground/80 label-required">Color</label>
                                                <select name="color_tag" :disabled="!isEditing" class="mt-1 block w-full text-sm rounded-lg border-border disabled:opacity-50">
                                                    @foreach(['green', 'yellow', 'orange', 'red', 'purple', 'gray', 'blue'] as $col)
                                                        <option value="{{ $col }}" {{ $range->color_tag === $col ? 'selected' : '' }}>{{ ucfirst($col) }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="w-full md:w-20">
                                                <label class="block text-xs font-medium text-foreground/80 label-required">Order</label>
                                                <input type="number" name="display_order" value="{{ $isThisRangeOld ? old('display_order', $range->display_order) : $range->display_order }}" :disabled="!isEditing" class="mt-1 block w-full text-sm rounded-lg border-border disabled:opacity-50">
                                            </div>
                                            <div class="flex-shrink-0 flex gap-2 pb-1">
                                                <template x-if="!isEditing">
                                                    <button type="button" @click="isEditing = true" class="text-primary hover:text-accent font-medium text-sm px-2">Edit</button>
                                                </template>
                                                <template x-if="isEditing">
                                                    <div class="flex gap-2">
                                                        <button type="button" @click="{{ $range->is_official_default ? 'showWarning = true' : '$el.closest(\'form\').requestSubmit()' }}" class="text-green-600 hover:text-green-800 font-medium text-sm px-2">Save</button>
                                                        <button type="button" @click="isEditing = false" class="text-gray-500 hover:text-gray-700 font-medium text-sm px-2">Cancel</button>
                                                    </div>
                                                </template>
                                                <button type="button" @click="$refs.deleteForm.requestSubmit()" class="text-destructive hover:opacity-80 font-medium text-sm px-2" :disabled="isEditing">Delete</button>
                                            </div>
                                        </div>
                                        <div class="mt-2">
                                            <label class="block text-xs font-medium text-foreground/80">Description</label>
                                            <input type="text" name="description" value="{{ $isThisRangeOld ? old('description', $range->description) : $range->description }}" :disabled="!isEditing" class="mt-1 block w-full text-sm rounded-lg border-border disabled:opacity-50">
                                        </div>
                                        @if($range->is_official_default)
                                            <div class="mt-2 text-xs text-orange-600 flex items-center gap-1">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                                Official Default Band
                                            </div>
                                        @endif

                                        <!-- Warning Modal for Editing Official Default -->
                                        <div x-show="showWarning" class="fixed inset-0 z-50 overflow-y-auto" style="display: none;" aria-labelledby="modal-title-{{ $range->id }}" role="dialog" aria-modal="true">
                                            <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                                                <div x-show="showWarning" @click="showWarning = false" class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true"></div>
                                                <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
                                                <div x-show="showWarning" class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                                                    <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                                                        <div class="sm:flex sm:items-start">
                                                            <div class="mx-auto flex-shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-red-100 sm:mx-0 sm:h-10 sm:w-10">
                                                                <svg class="h-6 w-6 text-red-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                                                </svg>
                                                            </div>
                                                            <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left">
                                                                <h3 class="text-lg leading-6 font-medium text-gray-900" id="modal-title-{{ $range->id }}">Edit Official Standard?</h3>
                                                                <div class="mt-2">
                                                                    <p class="text-sm text-gray-500">
                                                                        This is an officially published clinical cutoff (DASS-21). Editing this means your interpretation will no longer match the validated published standard. Are you sure you want to proceed?
                                                                    </p>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                                                        <button type="submit" class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-red-600 text-base font-medium text-white hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 sm:ml-3 sm:w-auto sm:text-sm">
                                                            Yes, Update Range
                                                        </button>
                                                        <button type="button" @click="showWarning = false" class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">
                                                            Cancel
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </form>
                                    
                                    <form method="POST" action="{{ route('interpretation-ranges.destroy', ['question_category' => $category, 'range' => $range]) }}" data-confirm-password data-confirm-action="interpretation_ranges.destroy" data-confirm="delete" data-confirm-title="Delete Interpretation Range" data-confirm-message="Enter your current password to delete this clinical interpretation range." x-ref="deleteForm" class="hidden">
                                        @csrf
                                        @method('DELETE')
                                    </form>
                                    </div>
                                @endforeach

                                <!-- Add New Range -->
                                <div class="mt-8 border-t border-border pt-6">
                                    <h4 class="text-md font-heading font-medium text-foreground mb-4">Add New Range</h4>
                                    <form method="POST" action="{{ route('interpretation-ranges.store', $category) }}" data-confirm="save" data-confirm-title="Add Interpretation Range" class="bg-white p-4 rounded-xl border border-dashed border-primary/50">
                                        @csrf
                                        <div class="flex flex-wrap md:flex-nowrap gap-4 items-end">
                                            <div class="w-full md:w-32">
                                                <label class="block text-xs font-medium text-foreground/80">Subscale</label>
                                                <input type="text" name="subscale_tag" value="{{ old('subscale_tag') }}" class="mt-1 block w-full text-sm rounded-lg border-border">
                                            </div>
                                            <div class="w-full md:w-20">
                                                <label class="block text-xs font-medium text-foreground/80 label-required">Min</label>
                                                <input type="number" name="min_score" value="{{ old('min_score') }}" class="mt-1 block w-full text-sm rounded-lg border-border" required>
                                            </div>
                                            <div class="w-full md:w-20">
                                                <label class="block text-xs font-medium text-foreground/80 label-required">Max</label>
                                                <input type="number" name="max_score" value="{{ old('max_score') }}" class="mt-1 block w-full text-sm rounded-lg border-border" required>
                                            </div>
                                            <div class="w-full md:w-40">
                                                <label class="block text-xs font-medium text-foreground/80 label-required">Label</label>
                                                <input type="text" name="label" value="{{ old('label') }}" class="mt-1 block w-full text-sm rounded-lg border-border" required>
                                            </div>
                                            <div class="w-full md:w-32">
                                                <label class="block text-xs font-medium text-foreground/80 label-required">Color</label>
                                                <select name="color_tag" class="mt-1 block w-full text-sm rounded-lg border-border" required>
                                                    @foreach(['green', 'yellow', 'orange', 'red', 'purple', 'gray', 'blue'] as $col)
                                                        <option value="{{ $col }}" {{ old('color_tag') === $col ? 'selected' : '' }}>{{ ucfirst($col) }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="w-full md:w-20">
                                                <label class="block text-xs font-medium text-foreground/80 label-required">Order</label>
                                                <input type="number" name="display_order" value="{{ old('display_order', 0) }}" class="mt-1 block w-full text-sm rounded-lg border-border" required>
                                            </div>
                                            <div class="flex-shrink-0 flex gap-2 pb-1">
                                                <button type="submit" class="btn-primary text-sm px-4 py-2">Add</button>
                                            </div>
                                        </div>
                                        <div class="mt-2">
                                            <label class="block text-xs font-medium text-foreground/80">Description</label>
                                            <input type="text" name="description" value="{{ old('description') }}" class="mt-1 block w-full text-sm rounded-lg border-border">
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                </div>

                <!-- Bulk Add Modal (inside questionCategoryForm x-data scope) -->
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
            const validResponseTypes = ['default', 'multiple_choice', 'multiple_select', 'likert_scale', 'likert_matrix', 'text'];
            const defaultResponseConfig = () => ({
                scale_min: 1,
                scale_max: 5,
                scale_labels: {},
                rows: [{ key: 'r1', label: '' }]
            });
            const normalizeResponseConfig = (cfg) => {
                const base = defaultResponseConfig();
                if (!cfg || typeof cfg !== 'object') return base;
                const rows = Array.isArray(cfg.rows) ? cfg.rows : Object.values(cfg.rows || {});
                return {
                    scale_min: cfg.scale_min !== undefined && cfg.scale_min !== '' ? Number(cfg.scale_min) : 1,
                    scale_max: cfg.scale_max !== undefined && cfg.scale_max !== '' ? Number(cfg.scale_max) : 5,
                    scale_labels: (cfg.scale_labels && typeof cfg.scale_labels === 'object') ? { ...cfg.scale_labels } : {},
                    rows: rows.length > 0 ? rows.map((r, i) => ({ key: r?.key || ('r' + (i + 1)), label: r?.label || '' })) : [{ key: 'r1', label: '' }]
                };
            };

            // Load old input if exists, otherwise load from DB model
            let oldItems = @json(old('items'));
            if (typeof oldItems === 'object' && oldItems !== null && !Array.isArray(oldItems)) {
                oldItems = Object.values(oldItems);
            }
            if (!oldItems || oldItems.length === 0) {
                // Map the DB items
                let dbItems = @json($category->questionItems);
                oldItems = dbItems.map(item => {
                    const optionsString = (item.options && Array.isArray(item.options)) ? item.options.join('\n') : '';
                    const conds = Array.isArray(item.conditions) ? item.conditions : [];
                    const grouped = {};
                    conds.forEach(c => {
                        const gIdx = c.group_index ?? 0;
                        if (!grouped[gIdx]) grouped[gIdx] = { rules: [] };
                        grouped[gIdx].rules.push({
                            parent_item_number: c.parent_item ? String(c.parent_item.item_number) : '',
                            trigger_values: Array.isArray(c.trigger_values) ? c.trigger_values.map(String) : []
                        });
                    });
                    const conditionGroups = Object.keys(grouped).sort((a, b) => Number(a) - Number(b)).map(k => grouped[k]);
                    const hasConds = conditionGroups.length > 0;
                    const respType = validResponseTypes.includes(item.response_type) ? item.response_type : 'default';
                    return {
                        id: item.id,
                        item_number: item.item_number,
                        prompt: item.prompt,
                        options: optionsString,
                        response_type: respType,
                        response_config: normalizeResponseConfig(item.response_config),
                        question_part_id: item.question_part_id ? String(item.question_part_id) : '',
                        useCustomOptions: !['text', 'likert_scale', 'likert_matrix'].includes(respType) && optionsString.trim() !== '',
                        isConditional: hasConds,
                        hadSavedConditions: hasConds,
                        conditionGroups: hasConds ? conditionGroups : [{ rules: [{ parent_item_number: '', trigger_values: [] }] }],
                        question_subcategory_id: item.question_subcategory_id || ''
                    };
                });
            } else {
                const dbConditionalIds = new Set(@json($category->questionItems->filter(fn ($q) => $q->conditions->isNotEmpty())->pluck('id')->all()).map(Number));
                // Ensure IDs exist for alpine key binding
                oldItems = oldItems.map((item, index) => {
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
                    const itemId = item.id || Date.now() + index;
                    const respType = validResponseTypes.includes(item.response_type) ? item.response_type : 'default';
                    return {
                        ...item,
                        id: itemId,
                        response_type: respType,
                        response_config: normalizeResponseConfig(item.response_config),
                        question_part_id: item.question_part_id !== undefined && item.question_part_id !== null ? String(item.question_part_id) : '',
                        isConditional: isCond,
                        hadSavedConditions: dbConditionalIds.has(Number(itemId)),
                        conditionGroups: (isCond && normalizedGroups.length > 0) ? normalizedGroups : [{ rules: [{ parent_item_number: '', trigger_values: [] }] }]
                    };
                });
            }

            // Ensure unique UIDs for alpine key binding
            oldItems = oldItems.map((item, index) => {
                const respType = validResponseTypes.includes(item.response_type) ? item.response_type : 'default';
                return {
                    ...item,
                    uid: 'existing_' + (item.id || Date.now() + index),
                    response_type: respType,
                    response_config: normalizeResponseConfig(item.response_config),
                    question_part_id: item.question_part_id !== undefined && item.question_part_id !== null ? String(item.question_part_id) : '',
                    useCustomOptions: item.useCustomOptions ?? ((!['text', 'likert_scale', 'likert_matrix'].includes(respType) && item.options && item.options.trim() !== '') ? true : false),
                    isConditional: item.isConditional ?? false,
                    hadSavedConditions: item.hadSavedConditions ?? false,
                    conditionGroups: item.conditionGroups ?? [{ rules: [{ parent_item_number: '', trigger_values: [] }] }]
                };
            });

            let oldParts = @json(old('parts'));
            if (typeof oldParts === 'object' && oldParts !== null && !Array.isArray(oldParts)) {
                oldParts = Object.values(oldParts);
            }
            if (!oldParts || oldParts.length === 0) {
                let dbParts = @json($category->parts);
                oldParts = dbParts.map(part => ({
                    id: part.id,
                    temp_id: String(part.id),
                    title: part.title,
                    description: part.description || '',
                    display_order: part.display_order
                }));
            } else {
                oldParts = oldParts.map((part, index) => ({
                    ...part,
                    id: part.id || null,
                    temp_id: part.id ? String(part.id) : (part.temp_id || ('part_' + Date.now() + '_' + index)),
                    title: part.title || '',
                    description: part.description || '',
                    display_order: part.display_order || (index + 1)
                }));
            }

            let oldSubcategories = @json(old('subcategories'));
            if (typeof oldSubcategories === 'object' && oldSubcategories !== null && !Array.isArray(oldSubcategories)) {
                oldSubcategories = Object.values(oldSubcategories);
            }
            if (!oldSubcategories || oldSubcategories.length === 0) {
                let dbSubs = @json($category->subcategories);
                oldSubcategories = dbSubs.map(sub => ({
                    id: sub.id,
                    temp_id: sub.id,
                    name: sub.name,
                    display_order: sub.display_order
                }));
            } else {
                oldSubcategories = oldSubcategories.map((sub, index) => ({
                    ...sub,
                    temp_id: sub.id || sub.temp_id || 'temp_' + Date.now() + index
                }));
            }

            // Handle Correlated Pairs
            let oldPairs = @json(old('pairs'));
            if (typeof oldPairs === 'object' && oldPairs !== null && !Array.isArray(oldPairs)) {
                oldPairs = Object.values(oldPairs);
            }
            if (!oldPairs || oldPairs.length === 0) {
                let dbPairs = @json($category->correlatedPairs);
                oldPairs = dbPairs.map(pair => ({
                    id: pair.id,
                    question_item_id_a: pair.question_item_id_a,
                    question_item_id_b: pair.question_item_id_b,
                    relationship_type: pair.relationship_type,
                    contradiction_threshold: pair.contradiction_threshold,
                    notes: pair.notes || ''
                }));
            }

            oldPairs = oldPairs.map((pair, index) => ({
                ...pair,
                uid: 'pair_existing_' + (pair.id || Date.now() + index)
            }));

            return {
                activeTab: '{{ session('activeTab', 'items') }}',
                scaleType: '{{ old("scale_type", $category->scale_type) }}',
                scaleMin: @json(old('scale_min', $category->scale_min ?? '')),
                scaleMax: @json(old('scale_max', $category->scale_max ?? '')),
                defaultOptionsText: @json(old('default_options', is_array($category->default_options) ? implode("\n", $category->default_options) : '')),
                scaleLabels: @json(old('scale_labels', $category->scale_labels ?? (object)[])),
                items: oldItems,
                parts: oldParts,
                subcategories: oldSubcategories,
                pairs: oldPairs,
                isLocked: {{ $category->isDynamicallyLocked() ? 'true' : 'false' }},
                showBulkAddModal: false,
                bulkAddText: '',
                bulkAddTargetSubId: '',
                bulkAddSuccessMessage: '',
                processBulkAdd() {
                    if (this.isLocked) return;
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
                            id: null,
                            item_number: maxNum,
                            prompt: line,
                            options: '',
                            response_type: 'default',
                            response_config: defaultResponseConfig(),
                            question_part_id: '',
                            useCustomOptions: false,
                            isConditional: false,
                            hadSavedConditions: false,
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
                    if (this.isLocked) return;
                    const nextNum = this.items.length > 0 
                        ? Math.max(...this.items.map(i => parseInt(i.item_number) || 0)) + 1 
                        : 1;
                        
                    this.items.push({
                        uid: 'new_' + Date.now(),
                        id: null,
                        item_number: nextNum,
                        prompt: '',
                        options: '',
                        response_type: 'default',
                        response_config: defaultResponseConfig(),
                        question_part_id: '',
                        useCustomOptions: false,
                        isConditional: false,
                        hadSavedConditions: false,
                        conditionGroups: [{ rules: [{ parent_item_number: '', trigger_values: [] }] }],
                        question_subcategory_id: subId || ''
                    });
                },
                onResponseTypeChange(item) {
                    if (this.isLocked) return;
                    if (['text', 'likert_scale', 'likert_matrix'].includes(item.response_type)) {
                        item.useCustomOptions = false;
                        item.options = '';
                    } else if (['multiple_choice', 'multiple_select'].includes(item.response_type) && this.scaleType !== 'multiple_choice_unscored') {
                        item.useCustomOptions = true;
                    }
                    if (!item.response_config) {
                        item.response_config = defaultResponseConfig();
                    }
                },
                likertScalePoints(cfg) {
                    if (!cfg) return [];
                    const min = parseInt(cfg.scale_min);
                    const max = parseInt(cfg.scale_max);
                    if (isNaN(min) || isNaN(max) || max <= min || (max - min) > 15) return [];
                    const pts = [];
                    for (let v = min; v <= max; v++) pts.push(v);
                    return pts;
                },
                addMatrixRow(item) {
                    if (this.isLocked) return;
                    if (!item.response_config) item.response_config = defaultResponseConfig();
                    if (!Array.isArray(item.response_config.rows)) item.response_config.rows = [];
                    const nextIdx = item.response_config.rows.length + 1;
                    item.response_config.rows.push({ key: 'r' + Date.now() + '_' + nextIdx, label: '' });
                },
                removeMatrixRow(item, rIdx) {
                    if (this.isLocked) return;
                    if (item.response_config?.rows?.length > 1) {
                        item.response_config.rows.splice(rIdx, 1);
                    }
                },
                addPart() {
                    if (this.isLocked) return;
                    const nextOrder = this.parts.length > 0
                        ? Math.max(...this.parts.map(p => parseInt(p.display_order) || 0)) + 1
                        : 1;
                    this.parts.push({
                        id: null,
                        temp_id: 'part_' + Date.now() + '_' + Math.floor(Math.random() * 1000),
                        title: '',
                        description: '',
                        display_order: nextOrder
                    });
                },
                removePart(index) {
                    if (this.isLocked) return;
                    const removed = this.parts[index];
                    const removedKey = String(removed?.id || removed?.temp_id || '');
                    this.parts.splice(index, 1);
                    if (removedKey) {
                        this.items.forEach(item => {
                            if (String(item.question_part_id || '') === removedKey) {
                                item.question_part_id = '';
                            }
                        });
                    }
                },
                movePart(index, delta) {
                    if (this.isLocked) return;
                    const target = index + delta;
                    if (target < 0 || target >= this.parts.length) return;
                    const tmp = this.parts[index];
                    this.parts[index] = this.parts[target];
                    this.parts[target] = tmp;
                    this.parts.forEach((p, i) => { p.display_order = i + 1; });
                },
                partHeaderForPreview(itemIndex) {
                    const item = this.items[itemIndex];
                    if (!item || !item.question_part_id) return null;
                    const prev = itemIndex > 0 ? this.items[itemIndex - 1] : null;
                    if (prev && String(prev.question_part_id || '') === String(item.question_part_id)) return null;
                    return this.parts.find(p => String(p.id || p.temp_id) === String(item.question_part_id)) || null;
                },
                availableParentItems(item) {
                    const currentNum = parseInt(item.item_number) || 0;
                    return this.items
                        .filter(other => other.uid !== item.uid && !['text', 'likert_matrix'].includes(other.response_type) && (parseInt(other.item_number) || 0) < currentNum)
                        .sort((a, b) => (parseInt(a.item_number) || 0) - (parseInt(b.item_number) || 0));
                },
                optionsForParent(parentItemNumber) {
                    const parentNum = parseInt(parentItemNumber);
                    if (isNaN(parentNum)) return [];
                    const parent = this.items.find(i => parseInt(i.item_number) === parentNum);
                    if (parent && parent.response_type === 'likert_scale') {
                        return this.likertScalePoints(parent.response_config).map(String);
                    }
                    if (parent && ['multiple_choice', 'multiple_select'].includes(parent.response_type)) {
                        const customLines = (parent.options || '').split('\n').map(l => l.trim()).filter(Boolean);
                        if (customLines.length > 0) return customLines;
                        return (this.defaultOptionsText || '').split('\n').map(l => l.trim()).filter(Boolean);
                    }
                    if (this.scaleType === 'numeric_scale') {
                        const min = parseInt(this.scaleMin);
                        const max = parseInt(this.scaleMax);
                        if (isNaN(min) || isNaN(max) || max < min) return [];
                        const opts = [];
                        for (let n = min; n <= max; n++) opts.push(String(n));
                        return opts;
                    }
                    const customLines = (parent && parent.options) ? parent.options.split('\n').map(l => l.trim()).filter(Boolean) : [];
                    if (customLines.length > 0) return customLines;
                    return (this.defaultOptionsText || '').split('\n').map(l => l.trim()).filter(Boolean);
                },
                toggleConditional(item) {
                    if (this.isLocked) return;
                    if (item.isConditional && (!item.conditionGroups || item.conditionGroups.length === 0)) {
                        item.conditionGroups = [{ rules: [{ parent_item_number: '', trigger_values: [] }] }];
                    }
                },
                addConditionGroup(item) {
                    if (this.isLocked) return;
                    item.conditionGroups.push({ rules: [{ parent_item_number: '', trigger_values: [] }] });
                },
                removeConditionGroup(item, gIdx) {
                    if (this.isLocked) return;
                    if (item.conditionGroups.length > 1) {
                        item.conditionGroups.splice(gIdx, 1);
                    }
                },
                addConditionRule(group) {
                    if (this.isLocked) return;
                    group.rules.push({ parent_item_number: '', trigger_values: [] });
                },
                removeConditionRule(item, gIdx, rIdx) {
                    if (this.isLocked) return;
                    if (item.conditionGroups[gIdx].rules.length > 1) {
                        item.conditionGroups[gIdx].rules.splice(rIdx, 1);
                    }
                },
                removeItem(index) {
                    if (this.isLocked) return;
                    this.items.splice(index, 1);
                },
                addSubcategory() {
                    if (this.isLocked) return;
                    const nextOrder = this.subcategories.length > 0 
                        ? Math.max(...this.subcategories.map(s => parseInt(s.display_order) || 0)) + 1 
                        : 1;
                        
                    this.subcategories.push({
                        id: null,
                        temp_id: 'temp_' + Date.now(),
                        name: '',
                        display_order: nextOrder
                    });
                },
                removeSubcategory(index) {
                    if (this.isLocked) return;
                    this.subcategories.splice(index, 1);
                },
                addPair() {
                    if (this.isLocked) return;
                    this.pairs.push({
                        uid: 'new_pair_' + Date.now(),
                        id: null,
                        question_item_id_a: '',
                        question_item_id_b: '',
                        relationship_type: 'similar',
                        contradiction_threshold: 75.00,
                        notes: ''
                    });
                },
                removePair(index) {
                    if (this.isLocked) return;
                    this.pairs.splice(index, 1);
                },
                get availableItems() {
                    return this.items.filter(i => i.id || i.prompt).map(i => ({
                        id: i.id || i.uid, // Fallback to uid if not saved yet (though relation needs real IDs)
                        label: `Item ${i.item_number}: ${i.prompt.substring(0, 30)}...`,
                        actualId: i.id
                    })).filter(i => i.actualId !== null);
                }
            }
        }
    </script>
</x-staff-layout>

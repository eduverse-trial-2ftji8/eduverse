<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            ['code' => 'free_trial', 'name_en' => 'Free Trial', 'name_ar' => 'تجربة مجانية', 'price_monthly' => 0, 'price_yearly' => 0, 'trial_days' => 14, 'sort_order' => 1,
                'limits' => ['students' => 25, 'courses' => 3, 'staff' => 1, 'storage_mb' => 500, 'video_minutes' => 60, 'ai_tokens' => 20000, 'custom_domains' => 0],
                'features' => ['branding' => false, 'advanced_analytics' => false]],
            ['code' => 'starter', 'name_en' => 'Starter', 'name_ar' => 'البداية', 'price_monthly' => 299, 'price_yearly' => 2990, 'trial_days' => 7, 'sort_order' => 2,
                'limits' => ['students' => 100, 'courses' => 10, 'staff' => 3, 'storage_mb' => 2000, 'video_minutes' => 300, 'ai_tokens' => 100000, 'custom_domains' => 0],
                'features' => ['branding' => true, 'advanced_analytics' => false]],
            ['code' => 'professional', 'name_en' => 'Professional', 'name_ar' => 'الاحترافية', 'price_monthly' => 699, 'price_yearly' => 6990, 'trial_days' => 7, 'sort_order' => 3,
                'limits' => ['students' => 500, 'courses' => 50, 'staff' => 10, 'storage_mb' => 10000, 'video_minutes' => 1500, 'ai_tokens' => 500000, 'custom_domains' => 1],
                'features' => ['branding' => true, 'advanced_analytics' => true]],
            ['code' => 'business', 'name_en' => 'Business', 'name_ar' => 'الأعمال', 'price_monthly' => 1499, 'price_yearly' => 14990, 'trial_days' => 0, 'sort_order' => 4,
                'limits' => ['students' => 2000, 'courses' => 200, 'staff' => 30, 'storage_mb' => 50000, 'video_minutes' => 6000, 'ai_tokens' => 2000000, 'custom_domains' => 3],
                'features' => ['branding' => true, 'advanced_analytics' => true, 'priority_support' => true]],
            ['code' => 'enterprise', 'name_en' => 'Enterprise', 'name_ar' => 'المؤسسات', 'price_monthly' => 0, 'price_yearly' => 0, 'trial_days' => 0, 'sort_order' => 5,
                'limits' => ['students' => 0, 'courses' => 0, 'staff' => 0, 'storage_mb' => 0, 'video_minutes' => 0, 'ai_tokens' => 0, 'custom_domains' => 0],
                'features' => ['branding' => true, 'advanced_analytics' => true, 'priority_support' => true, 'dedicated_infra' => true]],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::updateOrCreate(['code' => $plan['code']], $plan + ['currency' => 'EGP', 'is_active' => true]);
        }
    }
}
